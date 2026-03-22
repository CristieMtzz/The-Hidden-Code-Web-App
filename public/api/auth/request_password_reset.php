<?php
declare(strict_types=1);
// Endpoint: Solicitar recuperación de contraseña
// Genera un token de un solo uso con expiración y envía el enlace por correo usando PHPMailer
// Carga de entorno con phpdotenv para asegurar lectura de SMTP_* desde .env
if (file_exists(__DIR__ . '/../../../vendor/autoload.php')) {
    require_once __DIR__ . '/../../../vendor/autoload.php';
    if (class_exists('Dotenv\\Dotenv')) {
        $dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../../../');
        $dotenv->load();
    }
}
require_once __DIR__ . '/../../../config/app.php';
require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../../models/User.php';

header('Content-Type: application/json; charset=utf-8');

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        App::error('Método no permitido', 405);
    }
    $tokenCsrf = $_POST['csrf_token'] ?? '';
    if (!verify_csrf((string)$tokenCsrf)) {
        App::error('CSRF inválido', 403);
    }

    $email = trim((string)($_POST['email'] ?? ''));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        App::error('Correo electrónico inválido', 422);
    }

    // Búsqueda de usuario (sin revelar si existe o no)
    $user = User::findByEmail($email);
    // Creamos siempre la tabla si no existe, para garantizar funcionamiento en XAMPP
    $pdo = db();
    ensurePasswordResetsTable($pdo);

    // Si el usuario existe, generamos token y enviamos correo
    if ($user) {
        $token = bin2hex(random_bytes(32));
        $expiresAt = (new DateTimeImmutable('+15 minutes'))->format('Y-m-d H:i:s');

        // Invalidar tokens anteriores del mismo email
        $stmtOld = $pdo->prepare("UPDATE password_resets SET used = 1 WHERE email = ? AND used = 0");
        $stmtOld->execute([$email]);
        cleanupPasswordResetTokens($pdo);

        $stmt = $pdo->prepare("INSERT INTO password_resets (email, token, expires_at, used) VALUES (?, ?, ?, 0)");
        $stmt->execute([$email, $token, $expiresAt]);

        // Construcción de URL absoluta para el enlace de recuperación
        $scheme = ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')) ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $resetUrl = $scheme . '://' . $host . '/public/pages/user/reset_password.html?token=' . urlencode($token);

        $smtpError = null;
        $sent = sendResetEmail($email, $user['nombre'] ?? '', $resetUrl, $expiresAt, $smtpError);
        if (!$sent) {
            $sent = sendResetEmailNative($email, $user['nombre'] ?? '', $resetUrl, $expiresAt, $smtpError);
        }
        if ($sent) {
            App::success(null, 'Si el correo existe, te enviamos un enlace para restablecer la contraseña.');
        } else {
            $env = getenv('APP_ENV') ?: 'production';
            if ($env !== 'production') {
                App::success(['dev_reset_url' => $resetUrl, 'smtp_error' => $smtpError], 'Modo desarrollo: URL de restablecimiento incluida en la respuesta');
            } else {
                App::success(null, 'Si el correo existe, te enviamos un enlace para restablecer la contraseña.');
            }
        }
    } else {
        // Respuesta genérica para evitar enumeración de usuarios
        App::success(null, 'Si el correo existe, te enviamos un enlace para restablecer la contraseña.');
    }
} catch (Throwable $e) {
    App::error('Error al procesar la solicitud', 500, ['detail' => $e->getMessage()]);
}

/**
 * Crea la tabla password_resets si no existe
 * - token único
 * - expiración
 * - bandera de uso
 */
function ensurePasswordResetsTable(PDO $pdo): void {
    // Intentamos con FK hacia usuarios(email). Si falla por compatibilidad, hacemos fallback sin FK.
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS password_resets (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                email VARCHAR(255) NOT NULL,
                token VARCHAR(255) NOT NULL UNIQUE,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                expires_at DATETIME NOT NULL,
                used TINYINT(1) NOT NULL DEFAULT 0,
                PRIMARY KEY (id),
                INDEX idx_password_resets_email (email)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        // Intento de FK opcional (no esencial). Solo si existe índice único en usuarios(email)
        try {
            $pdo->exec("
                ALTER TABLE password_resets
                ADD CONSTRAINT fk_password_resets_email
                FOREIGN KEY (email) REFERENCES usuarios(email)
                ON DELETE CASCADE
            ");
        } catch (Throwable $e) {
            // Ignoramos si no se puede agregar el FK por compatibilidad
        }
    } catch (Throwable $e) {
        // Fallback mínimo (sin FK)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS password_resets (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                email VARCHAR(255) NOT NULL,
                token VARCHAR(255) NOT NULL UNIQUE,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                expires_at DATETIME NOT NULL,
                used TINYINT(1) NOT NULL DEFAULT 0,
                PRIMARY KEY (id),
                INDEX idx_password_resets_email (email)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
}

/**
 * Limpia tokens usados y expirados
 */
function cleanupPasswordResetTokens(PDO $pdo): void {
    try {
        $pdo->exec("DELETE FROM password_resets WHERE used = 1 OR expires_at < NOW()");
    } catch (Throwable $e) {
    }
}

/**
 * Envía el correo de restablecimiento usando PHPMailer y variables de entorno para SMTP (compatible con Gmail)
 */
function sendResetEmail(string $toEmail, string $toName, string $resetUrl, string $expiresAt, ?string &$smtpError = null): bool {
    $loaded = false;
    if (file_exists(__DIR__ . '/../../../vendor/autoload.php')) {
        require_once __DIR__ . '/../../../vendor/autoload.php';
        $loaded = true;
    } elseif (file_exists(__DIR__ . '/../../../PHPMailer/src/PHPMailer.php')) {
        require_once __DIR__ . '/../../../PHPMailer/src/PHPMailer.php';
        require_once __DIR__ . '/../../../PHPMailer/src/SMTP.php';
        require_once __DIR__ . '/../../../PHPMailer/src/Exception.php';
        $loaded = true;
    }

    if (!$loaded) {
        return false;
    }

    try {
        if (!extension_loaded('openssl')) {
            throw new Exception('Extensión OpenSSL no habilitada');
        }
        $host = ($_ENV['SMTP_HOST'] ?? 'smtp.gmail.com');
        $user = trim((string)($_ENV['SMTP_USER'] ?? ''));
        $pass = trim((string)($_ENV['SMTP_PASS'] ?? ''));
        $port = (int)($_ENV['SMTP_PORT'] ?? 587);
        $secure = strtolower((string)($_ENV['SMTP_SECURE'] ?? 'tls'));
        $fromName = (string)($_ENV['SMTP_FROM_NAME'] ?? 'The Hidden Code');
        $fromEmailEnv = (string)($_ENV['SMTP_FROM_EMAIL'] ?? '');

        if ($user === '' || $pass === '') {
            throw new Exception('SMTP_USER o SMTP_PASS faltan');
        }

        $env = getenv('APP_ENV') ?: 'production';
        $debugBuf = '';

        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        $mail->CharSet = 'UTF-8';
        $mail->isSMTP();
        $mail->Host = $host;
        $mail->SMTPAuth = true;
        $mail->Username = $user;
        $mail->Password = $pass;
        if ($secure === 'ssl') {
            $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
            $mail->Port = $port ?: 465;
        } else {
            $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = $port ?: 587;
        }
        $mail->SMTPAutoTLS = true;
        if ($env !== 'production') {
            $mail->SMTPDebug = PHPMailer\PHPMailer\SMTP::DEBUG_SERVER;
            $mail->Debugoutput = function($str, $level) use (&$debugBuf) { $debugBuf .= $str . "\n"; };
        }

        $fromEmail = $user;
        $mail->setFrom($fromEmail, $fromName);
        $mail->Sender = $user;
        if ($fromEmailEnv !== '' && strcasecmp($fromEmailEnv, $user) === 0) {
            $mail->addReplyTo($user, $fromName);
        }
        $mail->addAddress($toEmail, $toName);
        $mail->isHTML(true);
        $mail->Subject = 'Restablece tu contraseña — The Hidden Code';

        $expiresText = date('d/m/Y H:i', strtotime($expiresAt));
        $safeName = htmlspecialchars($toName !== '' ? $toName : 'Usuario', ENT_QUOTES, 'UTF-8');
        $safeEmail = htmlspecialchars($toEmail, ENT_QUOTES, 'UTF-8');
        $safeReset = htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8');
        $mail->Body = '
            <div style="font-family: Inter, sans-serif; color: #111; line-height: 1.6;">
                <h2 style="font-family: Anton, sans-serif; letter-spacing: 0.5px; color: #111;">Restablecer Contraseña</h2>
                <p style="margin:8px 0 0;">Hola <strong>' . $safeName . '</strong>, recibimos una solicitud para restablecer la contraseña de tu cuenta.</p>
                <p style="margin:4px 0 12px;">Cuenta: <strong>' . $safeEmail . '</strong></p>
                <p style="margin:4px 0 12px;">Este enlace es de un solo uso y expira el <strong>' . htmlspecialchars($expiresText, ENT_QUOTES, 'UTF-8') . '</strong>. Tu contraseña no cambiará hasta que completes el proceso.</p>
                <p style="margin: 20px 0;">
                    <a href="' . $safeReset . '" style="background:#fdb931;color:#111;padding:12px 18px;border-radius:6px;text-decoration:none;font-weight:bold;display:inline-block;">Restablecer contraseña</a>
                </p>
                <p style="margin:8px 0 0;">Si no solicitaste este cambio, ignora este mensaje. Nadie podrá modificar tu contraseña sin usar este enlace.</p>
                <hr style="border:none;border-top:1px solid #eee;margin:20px 0;">
                <p style="font-size:12px;color:#666;">Si el botón no funciona, copia y pega esta URL en tu navegador:<br>' . $safeReset . '</p>
            </div>
        ';
        $mail->AltBody = "Hola " . ($toName !== '' ? $toName : 'Usuario') . ",\n\n" .
            "Recibimos una solicitud para restablecer la contraseña de tu cuenta (" . $toEmail . ").\n" .
            "Este enlace es de un solo uso y expira el {$expiresText}.\n\n" .
            "Para continuar, visita:\n{$resetUrl}\n\n" .
            "Si no fuiste tú, ignora este mensaje; tu contraseña no cambiará.";

        $mail->send();
        return true;
    } catch (Throwable $e) {
        $smtpError = '';
        if (isset($mail) && is_object($mail)) {
            $smtpError = trim((string)$mail->ErrorInfo);
        }
        if ($smtpError === '') {
            $smtpError = $e->getMessage();
        }
        if (!empty($debugBuf)) {
            $smtpError .= ' | ' . $debugBuf;
        }
        return false;
    }
}

function sendResetEmailNative(string $toEmail, string $toName, string $resetUrl, string $expiresAt, ?string &$smtpError = null): bool {
    $subject = 'Restablece tu contraseña — The Hidden Code';
    $expiresText = date('d/m/Y H:i', strtotime($expiresAt));
    $safeName = htmlspecialchars($toName !== '' ? $toName : 'Usuario', ENT_QUOTES, 'UTF-8');
    $safeEmail = htmlspecialchars($toEmail, ENT_QUOTES, 'UTF-8');
    $safeReset = htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8');
    $body = '
        <div style="font-family: Inter, sans-serif; color: #111; line-height: 1.6;">
            <h2 style="font-family: Anton, sans-serif; letter-spacing: 0.5px; color: #111;">Restablecer Contraseña</h2>
            <p style="margin:8px 0 0;">Hola <strong>' . $safeName . '</strong>, recibimos una solicitud para restablecer la contraseña de tu cuenta.</p>
            <p style="margin:4px 0 12px;">Cuenta: <strong>' . $safeEmail . '</strong></p>
            <p style="margin:4px 0 12px;">Este enlace es de un solo uso y expira el <strong>' . htmlspecialchars($expiresText, ENT_QUOTES, 'UTF-8') . '</strong>. Tu contraseña no cambiará hasta que completes el proceso.</p>
            <p style="margin: 20px 0;">
                <a href="' . $safeReset . '" style="background:#fdb931;color:#111;padding:12px 18px;border-radius:6px;text-decoration:none;font-weight:bold;display:inline-block;">Restablecer contraseña</a>
            </p>
            <p style="margin:8px 0 0;">Si no solicitaste este cambio, ignora este mensaje. Nadie podrá modificar tu contraseña sin usar este enlace.</p>
            <hr style="border:none;border-top:1px solid #eee;margin:20px 0;">
            <p style="font-size:12px;color:#666;">Si el botón no funciona, copia y pega esta URL en tu navegador:<br>' . $safeReset . '</p>
        </div>
    ';
    $headers = [];
    $headers[] = 'MIME-Version: 1.0';
    $headers[] = 'Content-type: text/html; charset=UTF-8';
    $fromEmail = trim((string)($_ENV['SMTP_FROM_EMAIL'] ?? $_ENV['SMTP_USER'] ?? ''));
    $fromName = (string)($_ENV['SMTP_FROM_NAME'] ?? 'The Hidden Code');
    if ($fromEmail !== '') {
        $headers[] = 'From: ' . sprintf('"%s" <%s>', $fromName, $fromEmail);
        $headers[] = 'Reply-To: ' . $fromEmail;
    }
    $ok = @mail($toEmail, $subject, $body, implode("\r\n", $headers));
    if (!$ok) {
        $smtpError = 'mail() falló';
    }
    return (bool)$ok;
}
