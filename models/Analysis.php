<?php
require_once __DIR__ . '/../config/database.php';

class Analysis {
    
    // Get stats summary
    public static function getStats(int $userId): array {
        $pdo = Database::getConnection();
        
        // Ensure tables exist (Lazy Init)
        self::ensureTablesExist($pdo);
        
        // 1. Try to get from Summary Table
        $stmt = $pdo->prepare("SELECT * FROM user_stats_summary WHERE id_usuario = ?");
        $stmt->execute([$userId]);
        $summary = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Initialize values
        $rpe = $summary['last_rpe'] ?? null;
        $lastSessionVolume = $summary['last_volume'] ?? null;
        $routineCompletion = $summary['routine_progress'] ?? null;
        $constancy = $summary['constancy'] ?? null;
        $constancyDate = $summary['constancy_updated_at'] ?? null;
        
        $today = date('Y-m-d');
        $needsUpdate = false;
        $updates = [];

        // 2. RPE & Volume Fallback
        if ($rpe === null || $lastSessionVolume === null) {
            $stmt = $pdo->prepare("SELECT rpe, volumen_carga FROM daily_tracking WHERE id_usuario = ? ORDER BY fecha DESC LIMIT 1");
            $stmt->execute([$userId]);
            $lastTrack = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($lastTrack) {
                if ($rpe === null) {
                    $rpe = $lastTrack['rpe'];
                    $updates['last_rpe'] = $rpe;
                }
                if ($lastSessionVolume === null) {
                    $lastSessionVolume = $lastTrack['volumen_carga'];
                    $updates['last_volume'] = $lastSessionVolume;
                }
            } else {
                $rpe = 0;
                $lastSessionVolume = 0;
            }
        }

        // 3. Constancy (Recalculate if not from today)
        if ($constancy === null || $constancyDate !== $today) {
            $sevenDaysAgo = date('Y-m-d', strtotime('-7 days'));
            $stmt = $pdo->prepare("
                SELECT COUNT(DISTINCT fecha) 
                FROM (
                    SELECT fecha FROM daily_tracking WHERE id_usuario = ? AND fecha >= ?
                    UNION
                    SELECT DATE(fecha) as fecha FROM bitacora_logs WHERE id_usuario = ? AND fecha >= ?
                    UNION
                    SELECT DATE(fecha) as fecha FROM peso_logs WHERE id_usuario = ? AND fecha >= ?
                    UNION
                    SELECT DATE(fecha) as fecha FROM progreso_fotos WHERE id_usuario = ? AND fecha >= ?
                ) as activity
            ");
            $stmt->execute([
                $userId, $sevenDaysAgo, 
                $userId, $sevenDaysAgo, 
                $userId, $sevenDaysAgo,
                $userId, $sevenDaysAgo
            ]);
            $constancy = $stmt->fetchColumn();
            
            $updates['constancy'] = $constancy;
            $updates['constancy_updated_at'] = $today;
        }

        // 4. Routine Completion (Calculate if missing)
        if ($routineCompletion === null) {
            $stmt = $pdo->prepare("SELECT contenido FROM rutinas WHERE id_usuario = ?");
            $stmt->execute([$userId]);
            
            $totalExercises = 0;
            $completedExercises = 0;
            
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $jsonContent = $row['contenido'];
                if (empty($jsonContent)) continue;
                
                $content = json_decode($jsonContent, true);
                if (is_array($content)) {
                    foreach ($content as $exercise) {
                        $totalExercises++;
                        if (!empty($exercise['completed'])) {
                            $completedExercises++;
                        }
                    }
                }
            }
            $routineCompletion = $totalExercises > 0 ? round(($completedExercises / $totalExercises) * 100) : 0;
            $updates['routine_progress'] = $routineCompletion;
        }
        
        // 5. Update Summary Table if needed
        if (!empty($updates)) {
            self::updateSummary($userId, $updates);
        }
        
        // 6. Volume History (Graph) - Always fetch fresh for graph
        $stmt = $pdo->prepare("
            SELECT fecha, volumen_carga 
            FROM daily_tracking 
            WHERE id_usuario = ? 
            ORDER BY fecha ASC 
            LIMIT 30
        ");
        $stmt->execute([$userId]);
        $volumeData = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // 7. PRs (Top 5)
        $stmt = $pdo->prepare("
            SELECT id_pr, ejercicio, peso, fecha 
            FROM personal_records 
            WHERE id_usuario = ? 
            ORDER BY peso DESC 
            LIMIT 5
        ");
        $stmt->execute([$userId]);
        $prs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // 8. Body Weight History (Last 30 entries)
        $stmt = $pdo->prepare("
            SELECT fecha, peso 
            FROM peso_logs 
            WHERE id_usuario = ? 
            ORDER BY fecha ASC 
            LIMIT 30
        ");
        $stmt->execute([$userId]);
        $weightData = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        return [
            'rpe' => $rpe ?: 0,
            'constancy' => $constancy ?: 0,
            'routine_completion' => $routineCompletion,
            'volume_history' => $volumeData,
            'weight_history' => $weightData,
            'prs' => $prs
        ];
    }

    // Helper to update summary
    private static function updateSummary(int $userId, array $updates) {
        $pdo = Database::getConnection();
        
        // Prepare fields
        $fields = [];
        $values = [$userId];
        
        foreach ($updates as $key => $val) {
            $fields[] = "$key = ?";
            $values[] = $val;
        }
        
        if (empty($fields)) return;
        
        // Construct UPSERT query
        $columns = implode(", ", array_keys($updates));
        $placeholders = implode(", ", array_fill(0, count($updates), "?"));
        $updateClause = implode(", ", $fields);
        
        // We need to match the VALUES order for INSERT and UPDATE
        // INSERT INTO table (id, col1, col2) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE col1=?, col2=?
        // Params: [id, val1, val2, val1, val2]
        
        $sql = "INSERT INTO user_stats_summary (id_usuario, " . $columns . ") 
                VALUES (?, " . $placeholders . ") 
                ON DUPLICATE KEY UPDATE " . $updateClause;
        
        $params = array_merge([$userId], array_values($updates), array_values($updates));
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
    }
    
    // Add Daily Tracking
    public static function addTracking(int $userId, string $date, int $rpe, float $volume): bool {
        $pdo = Database::getConnection();
        
        // 1. Insert into daily_tracking (Source of Truth)
        $stmt = $pdo->prepare("
            INSERT INTO daily_tracking (id_usuario, fecha, rpe, volumen_carga)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE rpe = VALUES(rpe), volumen_carga = VALUES(volumen_carga)
        ");
        $result = $stmt->execute([$userId, $date, $rpe, $volume]);
        
        // 2. Update Summary Table (Fast Read Cache)
        if ($result) {
            // We update last_volume/rpe and INVALIDATE constancy (set date to null) so it recalculates next read
            $stmt = $pdo->prepare("
                INSERT INTO user_stats_summary (id_usuario, last_volume, last_rpe, constancy_updated_at)
                VALUES (?, ?, ?, NULL)
                ON DUPLICATE KEY UPDATE 
                    last_volume = VALUES(last_volume), 
                    last_rpe = VALUES(last_rpe),
                    constancy_updated_at = NULL
            ");
            $stmt->execute([$userId, $volume, $rpe]);
        }
        
        return $result;
    }
    
    // Add PR
    public static function addPR(int $userId, string $exercise, float $weight, string $date): bool {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("INSERT INTO personal_records (id_usuario, ejercicio, peso, fecha) VALUES (?, ?, ?, ?)");
        return $stmt->execute([$userId, $exercise, $weight, $date]);
    }

    // Delete PR
    public static function deletePR(int $userId, int $prId): bool {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("DELETE FROM personal_records WHERE id_pr = ? AND id_usuario = ?");
        return $stmt->execute([$prId, $userId]);
    }

    // Force update of routine progress (Call this when routine is completed)
    public static function updateRoutineProgress(int $userId): void {
        $pdo = Database::getConnection();
        
        // Calculate
        $stmt = $pdo->prepare("SELECT contenido FROM rutinas WHERE id_usuario = ?");
        $stmt->execute([$userId]);
        
        $totalExercises = 0;
        $completedExercises = 0;
        
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $jsonContent = $row['contenido'];
            if (empty($jsonContent)) continue;
            
            $content = json_decode($jsonContent, true);
            if (is_array($content)) {
                foreach ($content as $exercise) {
                    $totalExercises++;
                    if (!empty($exercise['completed'])) {
                        $completedExercises++;
                    }
                }
            }
        }
        
        $progress = $totalExercises > 0 ? round(($completedExercises / $totalExercises) * 100) : 0;
        
        // Update Summary
        $stmt = $pdo->prepare("
            INSERT INTO user_stats_summary (id_usuario, routine_progress)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE routine_progress = VALUES(routine_progress)
        ");
        $stmt->execute([$userId, $progress]);
    }

    private static function ensureTablesExist($pdo) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS daily_tracking (
                id_tracking INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                id_usuario INT UNSIGNED NOT NULL,
                fecha DATE NOT NULL,
                rpe INT UNSIGNED DEFAULT 0,
                volumen_carga FLOAT DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY idx_tracking_user_date (id_usuario, fecha),
                CONSTRAINT fk_tracking_user FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS personal_records (
                id_pr INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                id_usuario INT UNSIGNED NOT NULL,
                ejercicio VARCHAR(100) NOT NULL,
                peso FLOAT NOT NULL,
                fecha DATE NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_pr_user FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        // Optimización de Índices para Constancia
        // Asegurar índices en todas las tablas consultadas por UNION
        
        // 1. bitacora_logs (id_usuario, fecha)
        try {
            $pdo->exec("CREATE INDEX idx_bitacora_user_date ON bitacora_logs (id_usuario, fecha)");
        } catch (Exception $e) { /* Ignore if exists */ }

        // 2. peso_logs (id_usuario, fecha)
        try {
            $pdo->exec("CREATE INDEX idx_peso_user_date ON peso_logs (id_usuario, fecha)");
        } catch (Exception $e) { /* Ignore if exists */ }

        // 3. progreso_fotos (id_usuario, fecha)
        try {
            $pdo->exec("CREATE INDEX idx_fotos_user_date ON progreso_fotos (id_usuario, fecha)");
        } catch (Exception $e) { /* Ignore if exists */ }

        // Tabla de Resumen de Estadísticas
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS user_stats_summary (
                id_usuario INT UNSIGNED PRIMARY KEY,
                last_volume FLOAT DEFAULT 0,
                last_rpe INT UNSIGNED DEFAULT 0,
                routine_progress INT UNSIGNED DEFAULT 0,
                constancy INT UNSIGNED DEFAULT 0,
                constancy_updated_at DATE,
                last_updated TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                CONSTRAINT fk_summary_user FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
        
        // Add new columns if they don't exist (for migration)
        try {
            $pdo->exec("ALTER TABLE user_stats_summary ADD COLUMN constancy INT UNSIGNED DEFAULT 0");
        } catch (Exception $e) { /* Ignore */ }
        
        try {
            $pdo->exec("ALTER TABLE user_stats_summary ADD COLUMN constancy_updated_at DATE");
        } catch (Exception $e) { /* Ignore */ }
    }
}
