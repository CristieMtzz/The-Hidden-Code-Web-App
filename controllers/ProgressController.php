<?php
require_once __DIR__ . '/../models/Progress.php';
require_once __DIR__ . '/../config/app.php';

class ProgressController {
    
    // GET /proceso/peso
    public static function getWeight() {
        $user = App::authenticate();
        $viewUserId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : null;
        
        $targetId = ($viewUserId && ($user['rol'] === 'admin' || $user['rol'] === 'coach')) ? $viewUserId : $user['id_usuario'];
        
        $data = Weight::getByUserId($targetId);
        App::success($data);
    }

    // DELETE /proceso/fotos
    public static function deletePhotos() {
        $user = App::authenticate();
        require_csrf_ajax();
        $input = raw_json();
        
        if (!isset($input['id_progreso'])) {
            App::error('ID requerido', 400);
            return;
        }

        $id = (int)$input['id_progreso'];
        $record = PhotoProgress::getById($id);
        
        if (!$record) {
            App::error('Registro no encontrado', 404);
            return;
        }

        // Authorization: Owner OR Admin/Coach
        if ($record['id_usuario'] != $user['id_usuario'] && $user['rol'] !== 'admin' && $user['rol'] !== 'coach') {
            App::error('No autorizado', 403);
            return;
        }

        // Delete files
        $fields = ['foto_frente', 'foto_espalda', 'foto_perfil_der', 'foto_perfil_izq'];
        foreach ($fields as $field) {
            if (!empty($record[$field])) {
                $filepath = __DIR__ . '/../public/' . $record[$field];
                if (file_exists($filepath)) {
                    @unlink($filepath);
                }
            }
        }

        try {
            PhotoProgress::delete($id);
            App::success();
        } catch (Exception $e) {
            App::error($e->getMessage(), 500);
        }
    }
    
    // POST /proceso/peso
    public static function addWeight() {
        $user = App::authenticate();
        require_csrf_ajax();
        $input = raw_json();
        
        if (empty($input['peso'])) {
            App::error('Peso requerido', 400);
            return;
        }
        
        $unidad = $input['unidad'] ?? 'kg';
        if (!in_array($unidad, ['kg', 'lbs'])) $unidad = 'kg';
        
        try {
            Weight::create($user['id_usuario'], (float)$input['peso'], $unidad);
            App::success();
        } catch (Exception $e) {
            App::error($e->getMessage(), 500);
        }
    }
    
    // GET /proceso/fotos
    public static function getPhotos() {
        $user = App::authenticate();
        $viewUserId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : null;
        
        $targetId = ($viewUserId && ($user['rol'] === 'admin' || $user['rol'] === 'coach')) ? $viewUserId : $user['id_usuario'];
        
        $data = PhotoProgress::getByUserId($targetId);
        App::success($data);
    }
    
    // POST /proceso/fotos
    public static function uploadPhotos() {
        $user = App::authenticate();
        require_csrf_ajax();
        
        if (empty($_FILES)) {
            App::error('No se subieron archivos', 400);
            return;
        }

        // Determine Target User (for Coaches/Admins)
        $targetId = $user['id_usuario'];
        if (isset($_POST['user_id']) && ($user['rol'] === 'admin' || $user['rol'] === 'coach')) {
            $targetId = (int)$_POST['user_id'];
        }
        
        // Define and create upload directory
        $baseDir = __DIR__ . '/../public/uploads/photos/';
        if (!is_dir($baseDir)) {
            @mkdir($baseDir, 0777, true);
        }
        $uploadDir = rtrim($baseDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        
        $paths = [];
        $types = ['frente', 'espalda', 'perfil_der', 'perfil_izq'];
        
        foreach ($types as $type) {
            if (isset($_FILES[$type]) && $_FILES[$type]['error'] === UPLOAD_ERR_OK) {
                // Prefer unique, stable filenames linked to target user
                $suffix = date('Ymd_His') . '_' . bin2hex(random_bytes(4));
                $filename = $targetId . '_' . $type . '_' . $suffix . '.jpg';
                $targetPath = $uploadDir . $filename;
                $saved = false;

                try {
                    // 1. Try to optimize (compress & resize)
                    if (self::optimizeImage($_FILES[$type]['tmp_name'], $targetPath)) {
                        // Verify file creation
                        if (file_exists($targetPath) && filesize($targetPath) > 0) {
                            $saved = true;
                            $paths[$type] = 'uploads/photos/' . $filename;
                        }
                    } 
                    
                    // 2. Fallback: Direct move if optimization failed or file wasn't created
                    if (!$saved) {
                        // Force lowercase extension for Linux/Hostinger compatibility
                        $ext = strtolower(pathinfo($_FILES[$type]['name'], PATHINFO_EXTENSION));
                        // Prevent dangerous extensions
                        if (in_array($ext, ['php', 'php5', 'phtml', 'html', 'js', 'exe', 'sh'])) {
                            continue; // Skip dangerous files
                        }
                        
                        $filenameOrig = $targetId . '_' . $type . '_' . $suffix . '.' . $ext;
                        $targetPathOrig = $uploadDir . $filenameOrig;
                        
                        if (move_uploaded_file($_FILES[$type]['tmp_name'], $targetPathOrig)) {
                            // Verify file exists after move
                            if (file_exists($targetPathOrig) && filesize($targetPathOrig) > 0) {
                                $paths[$type] = 'uploads/photos/' . $filenameOrig;
                                $saved = true;
                            }
                        }
                    }
                } catch (Throwable $e) {
                     // 3. Emergency Fallback on crash
                     $ext = pathinfo($_FILES[$type]['name'], PATHINFO_EXTENSION);
                     $filenameCrash = $targetId . '_' . $type . '_' . $suffix . '_err.' . $ext;
                     $targetPathCrash = $uploadDir . $filenameCrash;
                     
                     if (move_uploaded_file($_FILES[$type]['tmp_name'], $targetPathCrash)) {
                         $paths[$type] = 'uploads/photos/' . $filenameCrash;
                     }
                }
            }
        }
        
        if (empty($paths)) {
            App::error('Error al procesar imágenes. Verifique formato o permisos.', 500);
            return;
        }
        
        try {
            PhotoProgress::create($targetId, $paths);
            App::success();
        } catch (Exception $e) {
            App::error($e->getMessage(), 500);
        }
    }

    /**
     * Resizes and compresses image to max 1200px and 80% quality JPEG
     */
    private static function optimizeImage($source, $destination, $maxWidth = 1200, $quality = 80) {
        $info = @getimagesize($source);
        if ($info === false) return false;

        $width = $info[0];
        $height = $info[1];
        $mime = $info['mime'];

        switch ($mime) {
            case 'image/jpeg': $image = imagecreatefromjpeg($source); break;
            case 'image/png': $image = imagecreatefrompng($source); break;
            case 'image/webp': 
                if (function_exists('imagecreatefromwebp')) {
                    $image = imagecreatefromwebp($source);
                } else {
                    return false; 
                }
                break;
            default: return false; 
        }

        if (!$image) return false;

        // Calculate new dimensions
        if ($width > $maxWidth || $height > $maxWidth) {
            $ratio = $width / $height;
            if ($width > $height) {
                $newWidth = $maxWidth;
                $newHeight = $maxWidth / $ratio;
            } else {
                $newHeight = $maxWidth;
                $newWidth = $maxWidth * $ratio;
            }
        } else {
            $newWidth = $width;
            $newHeight = $height;
        }

        $newImage = imagecreatetruecolor((int)$newWidth, (int)$newHeight);
        
        // Fill white background (prevent black background on transparent PNGs)
        $white = imagecolorallocate($newImage, 255, 255, 255);
        imagefilledrectangle($newImage, 0, 0, (int)$newWidth, (int)$newHeight, $white);

        // Resize
        imagecopyresampled($newImage, $image, 0, 0, 0, 0, (int)$newWidth, (int)$newHeight, $width, $height);

        // Save as JPEG
        $result = imagejpeg($newImage, $destination, $quality);

        imagedestroy($image);
        imagedestroy($newImage);

        return $result;
    }

    // DELETE /proceso/peso
    public static function deleteWeight() {
        $user = App::authenticate();
        require_csrf_ajax();
        $input = raw_json();
        
        if (!isset($input['id_peso'])) {
            App::respond(['error' => 'ID requerido'], 400);
            return;
        }

        $id = (int)$input['id_peso'];
        $record = Weight::getById($id);
        
        if (!$record) {
            App::respond(['error' => 'Registro no encontrado'], 404);
            return;
        }

        // Authorization: Owner OR Admin/Coach
        if ($record['id_usuario'] != $user['id_usuario'] && $user['rol'] !== 'admin' && $user['rol'] !== 'coach') {
            App::respond(['error' => 'No autorizado'], 403);
            return;
        }

        try {
            Weight::delete($id);
            App::respond(['success' => true]);
        } catch (Exception $e) {
            App::respond(['error' => $e->getMessage()], 500);
        }
    }
}
