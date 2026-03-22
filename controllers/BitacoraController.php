<?php
require_once __DIR__ . '/../models/Bitacora.php';
require_once __DIR__ . '/../config/app.php';

class BitacoraController {
    
    // GET /bitacora
    public static function index() {
        $user = App::authenticate();
        
        // Admin/Coach can view other users' logs
        $viewUserId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : null;
        
        if ($viewUserId && ($user['rol'] === 'admin' || $user['rol'] === 'coach')) {
            $logs = Bitacora::getByUserId($viewUserId);
        } else {
            $logs = Bitacora::getByUserId($user['id_usuario']);
        }
        
        App::success($logs);
    }
    
    // POST /bitacora
    public static function store() {
        $user = App::authenticate();
        require_csrf_ajax();
        $input = raw_json();
        
        if (empty($input['titulo'])) {
            App::error('El título es requerido', 400);
            return;
        }
        
        // If admin/coach is creating for a user (optional, but good to have)
        // But usually bitacora is personal. Let's assume user creates their own for now,
        // or admin can create for them if user_id is passed and they have perm.
        
        $targetUserId = $user['id_usuario'];
        if (isset($input['user_id']) && ($user['rol'] === 'admin' || $user['rol'] === 'coach')) {
            $targetUserId = (int)$input['user_id'];
        }
        
        try {
            $id = Bitacora::create(
                $targetUserId,
                $input['titulo'],
                $input['contenido'] ?? ''
            );
            App::success(['id' => $id], 'Entrada guardada');
        } catch (Exception $e) {
            App::error($e->getMessage(), 500);
        }
    }
    
    // PUT /bitacora
    public static function update() {
        $user = App::authenticate();
        require_csrf_ajax();
        $input = raw_json();
        
        if (empty($input['id_log']) || empty($input['titulo'])) {
            App::respond(['error' => 'Datos incompletos'], 400);
            return;
        }
        
        $log = Bitacora::getById((int)$input['id_log']);
        if (!$log) {
            App::respond(['error' => 'Entrada no encontrada'], 404);
            return;
        }
        
        if ($user['rol'] !== 'admin' && $user['rol'] !== 'coach') {
            App::respond(['error' => 'No autorizado'], 403);
            return;
        }
        
        if (Bitacora::update((int)$input['id_log'], $input['titulo'], $input['contenido'] ?? '')) {
            App::respond(['success' => true]);
        } else {
            App::respond(['error' => 'Error al actualizar'], 500);
        }
    }
    
    // POST /bitacora?action=note
    public static function saveNote() {
        $user = App::authenticate();
        require_csrf_ajax();
        $input = raw_json();
        
        $id = isset($input['id_log']) ? (int)$input['id_log'] : 0;
        $nota = isset($input['nota']) ? trim((string)$input['nota']) : '';
        
        if ($id <= 0) {
            App::error('ID requerido', 400);
            return;
        }
        if ($nota === '') {
            App::error('Nota vacía', 400);
            return;
        }
        if (mb_strlen($nota) > 250) {
            $nota = mb_substr($nota, 0, 250);
        }
        
        $log = Bitacora::getById($id);
        if (!$log) {
            App::error('Entrada no encontrada', 404);
            return;
        }
        
        // Nota es personal: solo el dueño de la entrada puede guardarla
        if ((int)$log['id_usuario'] !== (int)$user['id_usuario']) {
            App::error('No autorizado', 403);
            return;
        }
        
        if (Bitacora::updateUserNote($id, (int)$log['id_usuario'], $nota)) {
            App::success();
        } else {
            App::error('Error al guardar nota', 500);
        }
    }
    
    // DELETE /bitacora
    public static function destroy() {
        $user = App::authenticate();
        require_csrf_ajax();
        $id = $_GET['id'] ?? null;
        if (!$id) {
            $input = raw_json();
            if (is_array($input)) {
                if (isset($input['id'])) {
                    $id = $input['id'];
                } elseif (isset($input['id_log'])) {
                    $id = $input['id_log'];
                }
            }
        }
        
        if (!$id) {
            App::error('ID requerido', 400);
            return;
        }
        
        $log = Bitacora::getById((int)$id);
        if (!$log) {
            App::error('Entrada no encontrada', 404);
            return;
        }
        
        if ($user['rol'] !== 'admin' && $user['rol'] !== 'coach') {
            App::error('No autorizado', 403);
            return;
        }
        
        if (Bitacora::delete((int)$id)) {
            App::success();
        } else {
            App::error('Error al eliminar', 500);
        }
    }
    
    public static function bulkDestroy() {
        $user = App::authenticate();
        require_csrf_ajax();
        if ($user['rol'] !== 'admin' && $user['rol'] !== 'coach') {
            App::error('No autorizado', 403);
            return;
        }
        $input = raw_json();
        $ids = (is_array($input) && isset($input['ids']) && is_array($input['ids'])) ? $input['ids'] : null;
        if (!$ids || count($ids) === 0) {
            App::error('IDs requeridos', 400);
            return;
        }
        $deleted = [];
        $failed = [];
        foreach ($ids as $rawId) {
            $lid = (int)$rawId;
            if ($lid <= 0) {
                $failed[] = $rawId;
                continue;
            }
            $log = Bitacora::getById($lid);
            if (!$log) {
                $failed[] = $lid;
                continue;
            }
            if (Bitacora::delete($lid)) {
                $deleted[] = $lid;
            } else {
                $failed[] = $lid;
            }
        }
        App::success([
            'deleted' => $deleted,
            'failed' => $failed,
            'deleted_count' => count($deleted),
            'failed_count' => count($failed)
        ]);
    }
}
