<?php
require_once __DIR__ . '/../controllers/AdminController.php';
/* DEBUG: admin_db.php ACTUALIZADO v1 */

// Check permissions and handle POST actions
$user = AdminController::ensureAdminOrCoach();
AdminController::handlePostAction($user);

$pdo = db();

// --- AJAX Handler for Lazy Loading ---
if (isset($_GET['ajax_section'])) {
    header('Content-Type: application/json');
    try {
        $section = $_GET['ajax_section'];
        $mappedSection = $section;
        if ($section === 'clients') $mappedSection = 'users';
        if ($section === 'achievements') $mappedSection = 'achievements';
        
        $sectionData = AdminController::getData($pdo, $mappedSection);
        
        $responseData = [];
        if ($section === 'achievements' && isset($sectionData['achCatalog'])) {
            // Force Catalog for achievements section
            $responseData = $sectionData['achCatalog'];
        } elseif (isset($sectionData[$mappedSection])) {
            $responseData = $sectionData[$mappedSection];
        } else {
            // Fallback: try to find the first non-empty array
            foreach ($sectionData as $key => $val) {
                if (is_array($val) && !empty($val)) {
                    $responseData = $val;
                    break;
                }
            }
        }
        
        echo json_encode(['success' => true, 'data' => $responseData]);
        exit;
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}
// -------------------------------------

// Initial Load: Dashboard Stats & Charts ONLY (No heavy tables)
$dashboardStats = AdminController::getDashboardStats($pdo);
extract($dashboardStats);

$chartsData = AdminController::getChartsData($pdo);
extract($chartsData);

// Initialize empty arrays to prevent Undefined Variable errors in the View
// These will be populated via AJAX when tabs are clicked
$users = [];
$subs = [];
$payments = [];
$comments = [];
$plans = [];
$routines = [];
$routineTemplates = [];
$achievements = [];
$achCatalog = [];
$stats = [];
$bitacora = [];
$weights = [];
$photos = [];
$siteBackups = [];

$flash = $_SESSION['flash'] ?? null;
if ($flash && is_array($flash)) {
    $message = $flash['type'] === 'success' ? ($flash['message'] ?? null) : null;
    $error = $flash['type'] === 'error' ? ($flash['message'] ?? null) : null;
} else {
    $message = null;
    $error = null;
}
unset($_SESSION['flash']);

$userRoleFilter = $_GET['user_role'] ?? '';
$userStatusFilter = $_GET['user_status'] ?? '';
$subStatusFilter = $_GET['sub_status'] ?? '';
$paymentStatusFilter = $_GET['payment_status'] ?? '';
$currentEnv = getenv('APP_ENV') ?: 'production';
$lastBackupAt = $_SESSION['last_backup_at'] ?? null;
$lastBackupText = $lastBackupAt ? date('d/m/Y H:i', strtotime((string)$lastBackupAt)) . ' (hora del servidor)' : 'no registrado en el sistema';
$diagnosticOutput = $_SESSION['diagnostic_output'] ?? null;
unset($_SESSION['diagnostic_output']);

function statusBadge($status) {
    $colors = [
        'activo' => 'green',
        'activa' => 'green',
        'exitoso' => 'green',
        'completada' => 'green',
        'user' => 'blue',
        'admin' => 'purple',
        'coach' => 'orange',
        'active' => 'green',
        'pendiente' => 'yellow',
        'pending' => 'yellow',
        'cancelada' => 'red',
        'vencida' => 'red',
        'fallido' => 'red',
        'banned' => 'red',
        'revoked' => 'red'
    ];
    $color = $colors[$status] ?? 'gray';
    return "<span class='badge badge-{$color}'>" . ucfirst($status ?? '') . "</span>";
}
function accountStatus($row) {
    $role = strtolower((string)($row['rol'] ?? 'user'));
    $ak = strtolower((string)($row['access_key_status'] ?? 'pending'));
    $us = strtolower((string)($row['user_status'] ?? ''));
    $hasActiveSub = !empty($row['plan_nombre']);
    $granted = ($role === 'admin' || $role === 'coach') || $hasActiveSub || ($ak === 'active') || ($us === 'active');
    return $granted ? 'activo' : 'inactivo';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel de Control | The Hidden Code</title>
    <link rel="icon" href="assets/img/icono.png" sizes="any">
    <link rel="icon" type="image/png" href="assets/img/icono.png">
    <link rel="apple-touch-icon" href="assets/img/icono.png">
    <link rel="manifest" href="manifest.json">
    <meta name="theme-color" content="#fdb931">
    <link rel="stylesheet" href="assets/css/estilos.css">
    <link href="https://fonts.googleapis.com/css2?family=Anton&family=Oswald:wght@300;400;500;600;700&family=Inter:wght@300;400;500;600&family=JetBrains+Mono:wght@400&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root {
            --bg-dark: #0a0a0a;
            --bg-card: #111;
            --border: #222;
            --text-main: #eee;
            --text-muted: #888;
            --accent: #fdb931; /* Updated to match main site Gold */
            --success: #10b981;
            --danger: #ef4444;
            --warning: #f59e0b;
        }
        body {
            background-color: var(--bg-dark);
            color: var(--text-main);
            font-family: 'Inter', sans-serif;
            padding: 0;
            margin: 0;
        }
        /* ... existing styles ... */
        
        /* Modal Style Updates */
        .modal {
            border-radius: 0;
            border: 1px solid #333;
        }
        .btn-primary-sm, .btn-full {
            border-radius: 0;
            font-family: 'Anton', sans-serif;
            letter-spacing: 1px;
        }
        .btn-outline, .client-card, .nav-card, .table-wrapper {
            border-radius: 0;
        }
        
        /* ... rest of styles ... */
        .dashboard-container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 40px 20px;
        }
        header {
            margin-bottom: 40px;
            border-bottom: 1px solid var(--border);
            padding-bottom: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        h1 {
            font-family: 'Anton', sans-serif;
            font-size: 32px;
            letter-spacing: 2px;
            margin: 0;
            color: var(--accent);
            text-transform: uppercase;
        }
        .subtitle {
            color: var(--text-muted);
            font-size: 14px;
            margin-top: 5px;
            font-family: 'Inter', sans-serif;
        }
        
        /* Main Nav */
        .main-nav {
            display: flex;
            gap: 20px;
            margin-bottom: 40px;
        }
        .nav-card {
            flex: 1;
            background: linear-gradient(180deg, #141414 0%, #0f0f0f 100%);
            border: 1px solid var(--border);
            padding: 22px;
            border-radius: 0;
            cursor: pointer;
            transition: all 0.25s;
            text-align: center;
            opacity: 0.6;
            box-shadow: 0 6px 18px rgba(0,0,0,0.25);
        }
        .nav-card:hover {
            border-color: rgba(253,185,49,0.6);
            opacity: 0.85;
            transform: translateY(-1px);
            box-shadow: 0 10px 28px rgba(0,0,0,0.35);
        }
        .nav-card.active {
            opacity: 1;
            background: radial-gradient(100% 100% at 50% 0%, rgba(253,185,49,0.09) 0%, rgba(253,185,49,0.02) 100%), linear-gradient(180deg, #141414 0%, #0f0f0f 100%);
            border-color: rgba(253,185,49,0.8);
            box-shadow: 0 0 0 1px rgba(253,185,49,0.2) inset, 0 12px 36px rgba(0,0,0,0.4);
        }
        .nav-card h3 {
            font-family: 'Anton', sans-serif;
            margin: 0;
            font-size: 19px;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: var(--text-main);
        }
        .nav-card p {
            font-size: 12px;
            color: var(--text-muted);
            margin: 5px 0 0 0;
        }
        .adminmgmt-nav {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            grid-auto-rows: 1fr;
            gap: 16px;
            margin-bottom: 24px;
        }
        .adminmgmt-btn {
            width: 100%;
            background: #171615;
            border: 1px solid var(--accent);
            color: var(--text-main);
            padding: 18px 20px;
            text-align: center;
            cursor: pointer;
            border-radius: 0;
            transition: background 0.2s, box-shadow 0.2s, border-color 0.2s;
            min-height: 84px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            gap: 4px;
            box-sizing: border-box;
        }
        .adminmgmt-btn:hover {
            background: rgba(253,185,49,0.06);
            box-shadow: 0 6px 22px rgba(253,185,49,0.08);
        }
        .adminmgmt-btn.active {
            background: rgba(253,185,49,0.08);
            border-color: var(--accent);
            box-shadow: inset 0 0 0 1px rgba(253,185,49,0.15);
        }
        .adminmgmt-btn .btn-title {
            font-family: 'Anton', sans-serif;
            font-size: 20px;
            letter-spacing: 1px;
            text-transform: uppercase;
            line-height: 1.1;
            white-space: normal;
            text-align: center;
        }
        .adminmgmt-btn .btn-subtitle {
            color: var(--text-muted);
            font-size: 12px;
            margin-top: 4px;
            line-height: 1.1;
            white-space: normal;
            text-align: center;
        }

        .stat-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 20px;
            margin-bottom: 28px;
        }
        .stat-card {
            background: linear-gradient(180deg, #151515 0%, #0f0f0f 100%);
            border: 1px solid #222;
            border-radius: 12px;
            padding: 22px;
            box-shadow: 0 8px 26px rgba(0,0,0,0.35);
            transition: transform .2s, box-shadow .2s, border-color .2s;
        }
        .stat-card:hover { transform: translateY(-1px); box-shadow: 0 12px 34px rgba(0,0,0,0.45); border-color: #2a2a2a; }
        .stat-card h3 {
            margin: 0 0 8px 0;
            color: #a3a3a3;
            font-size: 12px;
            letter-spacing: .8px;
            text-transform: uppercase;
            font-weight: 600;
        }
        .stat-value {
            font-size: 34px;
            font-family: 'Anton', sans-serif;
            line-height: 1;
        }
        .stat-accent .stat-value { color: var(--accent); }
        .stat-neutral .stat-value { color: #fff; }
        .stat-success .stat-value { color: var(--success); }

        .chart-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(420px, 1fr));
            gap: 22px;
        }
        .chart-card {
            background: linear-gradient(180deg, #141414 0%, #0f0f0f 100%);
            border: 1px solid #222;
            border-radius: 12px;
            padding: 22px;
            box-shadow: 0 8px 26px rgba(0,0,0,0.35);
        }
        .chart-card h3 {
            margin: 0 0 14px 0;
            color: #e5e5e5;
            font-size: 16px;
            font-family: 'Oswald', sans-serif;
            letter-spacing: .6px;
        }
        .chart-card table {
            width: 100%;
            margin-top: 14px;
            border-collapse: collapse;
            font-size: 12px;
            color: #ccc;
        }
        .chart-card th,
        .chart-card td {
            padding: 6px 0;
            border-bottom: 1px solid #2a2a2a;
        }
        .chart-card th { text-transform: uppercase; font-size: 11px; color: #9ca3af; letter-spacing: .6px; }
        .chart-card tr:last-child td { border-bottom: none; }

        /* Mobile optimizations for management buttons and cards */
        @media (max-width: 900px) {
            .adminmgmt-nav { grid-template-columns: repeat(3, 1fr) !important; gap: 12px; }
            .adminmgmt-btn { padding: 14px 12px; min-height: 84px; }
            .adminmgmt-btn .btn-title { font-size: 16px; letter-spacing: 0.5px; }
            .adminmgmt-btn .btn-subtitle { font-size: 11px; }
            .main-nav { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; }
            .nav-card { padding: 16px; }
            .nav-card h3 { font-size: 16px; letter-spacing: 0.5px; }
            .nav-card p { font-size: 11px; }
        }
        @media (max-width: 560px) {
            .adminmgmt-nav { grid-template-columns: repeat(3, 1fr) !important; gap: 8px; }
            .main-nav { grid-template-columns: 1fr; }
            .adminmgmt-btn { padding: 12px 10px; min-height: 84px; }
            .adminmgmt-btn .btn-title { font-size: 13px; line-height: 1.1; }
            .adminmgmt-btn .btn-subtitle { font-size: 10px; }
        }

        /* Tabs (Inner) */
        .tabs {
            display: flex;
            gap: 20px;
            margin-bottom: 30px;
            border-bottom: 1px solid var(--border);
            overflow-x: auto;
            overflow-y: hidden;
            scrollbar-width: thin; /* Firefox */
            white-space: nowrap;
        }
        .tabs::-webkit-scrollbar {
            height: 6px;
            width: 0px; /* Remove vertical scrollbar */
        }
        .tabs::-webkit-scrollbar-track {
            background: transparent;
        }
        .tabs::-webkit-scrollbar-thumb {
            background: #333;
            border-radius: 3px;
        }
        .tabs::-webkit-scrollbar-thumb:hover {
            background: #555;
        }
        .tab-btn {
            background: none;
            border: none;
            color: var(--text-muted);
            padding: 10px 0;
            font-size: 14px;
            cursor: pointer;
            text-transform: uppercase;
            letter-spacing: 1px;
            font-weight: 600;
            position: relative;
            transition: color 0.2s;
            white-space: nowrap;
            font-family: 'Oswald', sans-serif;
        }
        .tab-btn:hover { color: var(--text-main); }
        .tab-btn.active { color: var(--accent); }
        .tab-btn.active::after {
            content: '';
            position: absolute;
            bottom: -1px;
            left: 0;
            width: 100%;
            height: 2px;
            background: var(--accent);
        }

        /* Views */
        .view-container { display: none; animation: fadeIn 0.4s ease; }
        .view-container.active { display: block; }

        /* Sections (Inner Tabs) */
        .section { display: none; animation: fadeIn 0.3s ease; }
        .section.active { display: block; }
        
        @keyframes fadeIn { from { opacity: 0; transform: translateY(5px); } to { opacity: 1; transform: translateY(0); } }

        /* Clients Grid */
        .clients-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 22px;
        }
        .client-card {
            background: linear-gradient(180deg, #121212 0%, #0f0f0f 100%);
            border: 1px solid #1f1f1f;
            border-radius: 12px;
            padding: 20px;
            transition: transform 0.2s, box-shadow 0.2s, border-color 0.2s;
            display: flex;
            flex-direction: column;
            gap: 15px;
            box-shadow: 0 8px 28px rgba(0,0,0,0.35);
        }
        .client-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 14px 40px rgba(0,0,0,0.45);
            border-color: #2b2b2b;
        }
        .client-header {
            display: flex;
            justify-content: space-between;
            align-items: start;
        }
        .client-avatar {
            width: 48px;
            height: 48px;
            background: #1a1a1a;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Oswald', sans-serif;
            font-size: 20px;
            color: var(--accent);
            border: 1px solid #2a2a2a;
        }
        .client-info h3 {
            margin: 0;
            font-size: 17px;
            color: var(--text-main);
        }
        .client-info p {
            margin: 2px 0 0 0;
            font-size: 12px;
            color: var(--text-muted);
        }
        .client-actions {
            margin-top: auto;
            display: flex;
            gap: 10px;
        }
        .btn-full {
            flex: 1;
            background: var(--accent);
            color: #000;
            border: none;
            padding: 12px;
            border-radius: 8px;
            font-weight: 700;
            font-family: 'Oswald', sans-serif;
            text-transform: uppercase;
            cursor: pointer;
            text-decoration: none;
            text-align: center;
            font-size: 12px;
            letter-spacing: .5px;
            transition: filter 0.2s, transform 0.1s, box-shadow 0.2s;
            box-shadow: 0 6px 18px rgba(253,185,49,0.18);
        }
        .btn-full:hover { filter: brightness(1.06); }
        .btn-full:active { transform: translateY(1px); }
        .btn-outline {
            background: transparent;
            border: 1px solid #2a2a2a;
            color: var(--text-muted);
            padding: 10px;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.2s;
        }
        .btn-outline:hover { border-color: var(--text-main); color: var(--text-main); }

        /* Tables */
        .table-wrapper {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 12px;
            overflow-x: auto;
            box-shadow: 0 4px 20px rgba(0,0,0,0.2);
        }
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
            white-space: nowrap;
        }
        th, td {
            padding: 16px 24px;
            text-align: left;
            border-bottom: 1px solid var(--border);
        }
        th {
            background: rgba(20, 20, 20, 0.95);
            color: var(--text-muted);
            font-weight: 500;
            text-transform: uppercase;
            font-size: 11px;
            letter-spacing: 1px;
            position: sticky;
            top: 0;
            z-index: 10;
        }
        tr:last-child td { border-bottom: none; }
        tr:hover td { background: rgba(255,255,255,0.02); }

        /* Badges */
        .badge {
            display: inline-flex;
            align-items: center;
            padding: 4px 10px;
            border-radius: 99px;
            font-size: 10px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .badge-green { background: rgba(16, 185, 129, 0.15); color: #34d399; border: 1px solid rgba(16, 185, 129, 0.2); }
        .badge-red { background: rgba(239, 68, 68, 0.15); color: #f87171; border: 1px solid rgba(239, 68, 68, 0.2); }
        .badge-yellow { background: rgba(245, 158, 11, 0.15); color: #fbbf24; border: 1px solid rgba(245, 158, 11, 0.2); }
        .badge-gray { background: rgba(255, 255, 255, 0.1); color: #9ca3af; border: 1px solid rgba(255, 255, 255, 0.1); }

        .mono { font-family: 'JetBrains Mono', monospace; opacity: 0.7; font-size: 12px; }
        .empty-state { padding: 40px; text-align: center; color: var(--text-muted); font-style: italic; }

        .btn-back {
            text-decoration: none;
            color: var(--text-main);
            font-size: 13px;
            display: flex;
            align-items: center;
            gap: 8px;
            opacity: 0.7;
            transition: opacity 0.2s;
        }
        .btn-back:hover { opacity: 1; }

        /* Actions */
        .btn-icon {
            background: none;
            border: none;
            cursor: pointer;
            padding: 4px;
            border-radius: 4px;
            color: var(--text-muted);
            transition: all 0.2s;
        }
        .btn-icon:hover { background: rgba(255,255,255,0.1); color: var(--white); }
        .btn-icon.delete:hover { background: rgba(239,68,68,0.2); color: #ef4444; }
        .btn-action-group { display: flex; gap: 8px; }
        .actions-toolbar { display: flex; gap: 8px; flex-wrap: wrap; }
        .action-btn { display: inline-flex; align-items: center; gap: 6px; padding: 6px 10px; border: 1px solid #2a2a2a; background: #121212; color: #ddd; border-radius: 6px; font-size: 12px; text-transform: uppercase; letter-spacing: .4px; text-decoration: none; }
        .action-btn:hover { color: #fff; border-color: #3a3a3a; }
        .action-btn .action-label { display: inline; }
        .action-edit { border-color: #4b5563; }
        .action-space { border-color: #374151; }
        .action-routines { border-color: #2563eb; color: #93c5fd; }
        .action-access { border-color: #fdb931; color: #fdb931; }
        .action-revoke { border-color: #ef4444; color: #ef4444; }
        .action-revoke:hover { background: rgba(239,68,68,0.15); }
        @media (max-width: 800px) {
            .action-btn { padding: 6px; gap: 0; width: 32px; height: 32px; justify-content: center; border-radius: 4px; }
            .action-btn .action-label { display: none; }
        }

        .btn-primary-sm {
            background: var(--accent);
            color: #000;
            border: none;
            padding: 8px 16px;
            border-radius: 4px;
            font-weight: 600;
            cursor: pointer;
            font-family: 'Oswald', sans-serif;
            text-transform: uppercase;
        }

        /* Modal */
        .modal-overlay {
            position: fixed; top: 0; left: 0; width: 100%; height: 100%;
            background: rgba(0,0,0,0.8);
            display: none;
            justify-content: center;
            align-items: center;
            z-index: 100;
            backdrop-filter: blur(5px);
        }
        .modal {
            background: #1a1a1a;
            padding: 30px;
            border-radius: 12px;
            border: 1px solid var(--border);
            width: 100%;
            max-width: 500px;
            box-shadow: 0 20px 50px rgba(0,0,0,0.5);
            animation: modalPop 0.3s ease;
        }
        @keyframes modalPop { from { transform: scale(0.9); opacity: 0; } to { transform: scale(1); opacity: 1; } }
        
        .modal h2 { margin-top: 0; font-family: 'Anton', sans-serif; color: var(--accent); letter-spacing: 1px; text-transform: uppercase; }
        .swal2-popup.template-builder-modal {
            width: 900px !important;
            max-width: 95vw;
            padding: 24px 24px 20px;
            background: #050505;
            border-radius: 6px;
        }
        .swal2-popup.template-builder-modal .swal2-title {
            font-family: 'Anton', sans-serif;
            letter-spacing: 1px;
            text-transform: uppercase;
        }
        .swal2-popup.template-builder-modal .swal2-input {
            background: #0a0a0a;
            border: 1px solid #333;
            color: #fff;
        }
        /* Edit User Modal (Coach/Admin) */
        .swal2-popup.edit-user-modal {
            background: #0b0b0b;
            border: 1px solid #333;
            box-shadow: 0 24px 60px rgba(0,0,0,0.7);
            border-radius: 8px;
            padding: 22px 22px 18px;
            max-width: 520px !important;
        }
        .swal2-popup.edit-user-modal .swal2-title {
            font-family: 'Anton', sans-serif;
            letter-spacing: 1px;
            text-transform: uppercase;
            color: var(--accent);
            font-size: 20px;
            margin-bottom: 12px;
        }
        .swal2-popup.edit-user-modal .swal2-html-container {
            width: 100%;
            margin: 0;
        }
        .edit-user-grid { display: grid; grid-template-columns: 1fr; gap: 12px; }
        .edit-user-label { font-size: 11px; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 6px; }
        .swal2-popup.edit-user-modal .swal2-input, 
        .swal2-popup.edit-user-modal select.swal2-input {
            background: #0a0a0a;
            border: 1px solid #333;
            color: #fff;
            border-radius: 6px;
            padding: 10px 12px;
            height: auto;
            outline: none;
        }
        .swal2-popup.edit-user-modal .swal2-input:focus, 
        .swal2-popup.edit-user-modal select.swal2-input:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 2px rgba(253,185,49,0.2);
        }
        .swal2-popup.edit-user-modal .swal2-actions {
            display: flex; gap: 8px; justify-content: flex-end; margin-top: 18px;
        }
        .swal2-popup.edit-user-modal .swal2-confirm {
            background: var(--accent) !important;
            color: #000 !important;
            border: none !important;
            border-radius: 6px !important;
            font-family: 'Anton', sans-serif;
            letter-spacing: 0.8px;
            text-transform: uppercase;
        }
        .swal2-popup.edit-user-modal .swal2-cancel {
            background: #2a2a2a !important;
            color: #ddd !important;
            border: 1px solid #333 !important;
            border-radius: 6px !important;
            font-family: 'Anton', sans-serif;
            letter-spacing: 0.8px;
            text-transform: uppercase;
        }
        .form-group { margin-bottom: 16px; }
        .form-group label { display: block; margin-bottom: 8px; font-size: 12px; color: var(--text-muted); text-transform: uppercase; }
        .form-group input, .form-group select, .form-group textarea {
            width: 100%;
            padding: 10px;
            background: #0a0a0a;
            border: 1px solid #333;
            color: #fff;
            border-radius: 0;
            font-family: 'Inter', sans-serif;
            box-sizing: border-box; /* Fix padding issue */
        }
        .modal-actions { display: flex; justify-content: flex-end; gap: 10px; margin-top: 24px; }
        .btn-cancel { background: transparent; border: 1px solid #333; color: #ccc; padding: 8px 16px; border-radius: 0; cursor: pointer; text-transform: uppercase; letter-spacing: 1px; }

        .alert { padding: 12px; border-radius: 0; margin-bottom: 20px; font-size: 14px; }
        .alert-success { background: rgba(16, 185, 129, 0.2); color: #34d399; border: 1px solid rgba(16, 185, 129, 0.2); }
        .alert-error { background: rgba(239, 68, 68, 0.2); color: #f87171; border: 1px solid rgba(239, 68, 68, 0.2); }

        /* Template Builder Styles */
        .builder-day {
            background: linear-gradient(180deg, #101010 0%, #0c0c0c 100%);
            border: 1px solid #2a2a2a;
            padding: 16px;
            margin-bottom: 16px;
            border-radius: 0;
            box-shadow: 0 6px 18px rgba(0,0,0,0.35);
        }
        #template-builder-container {
            /* Styles handled inline for flex layout */
        }
        /* Custom Scrollbar for builder */
        #template-builder-container::-webkit-scrollbar { width: 8px; }
        #template-builder-container::-webkit-scrollbar-track { background: #111; }
        #template-builder-container::-webkit-scrollbar-thumb { background: #333; border-radius: 4px; }
        #template-builder-container::-webkit-scrollbar-thumb:hover { background: #555; }

        .builder-day-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 12px;
            padding-bottom: 8px;
            border-bottom: 1px dashed #2a2a2a;
        }
        .builder-day-title {
            width: 100%;
            background: #0a0a0a;
            border: 1px solid #333;
            color: #fdb931;
            font-family: 'Anton', sans-serif;
            font-size: 16px;
            padding: 8px;
            border-radius: 0;
        }
        .builder-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
            background: #0b0b0b;
            border-radius: 0;
            overflow: hidden;
        }
        .builder-table th {
            text-align: left;
            color: #888;
            font-weight: normal;
            padding: 8px 6px;
            border-bottom: 1px solid #222;
            white-space: nowrap;
            background: #121212;
        }
        .builder-table td {
            padding: 6px;
        }
        .builder-table tbody tr.builder-exercise-row {
            cursor: move;
            transition: background 0.1s ease;
        }
        .builder-table tbody tr.builder-exercise-row.dragging {
            opacity: 0.6;
            background: #0f0f0f;
        }
        .builder-table tbody tr:nth-child(odd) {
            background: #0e0e0e;
        }
        .builder-table tbody tr:hover {
            background: #131313;
        }
        .builder-table tbody tr.flash {
            animation: rowFlash 800ms ease;
        }
        @keyframes rowFlash {
            0% { background: #1a1a1a; }
            100% { background: transparent; }
        }
        .builder-input {
            width: 100%;
            background: #0a0a0a;
            border: 1px solid #333;
            color: #fff;
            padding: 8px 10px;
            border-radius: 0;
        }
        .tech-select-wrap {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .tech-select-wrap .tech-thumb {
            display: none;
            width: 84px;
            height: 48px;
            overflow: hidden;
            flex-shrink: 0;
            border: 1px solid #222;
            border-radius: 3px;
            background: #0a0a0a;
        }
        .tech-select-wrap .tech-thumb img {
            width: 100%;
            height: auto;
            display: block;
        }
        .btn-preview {
            background: #fdb931;
            color: #000;
            border: none;
            border-radius: 0;
            padding: 8px 10px;
            font-size: 12px;
            cursor: pointer;
        }
        .btn-preview:disabled {
            opacity: 0.5;
            cursor: default;
        }
        .btn-dup {
            background: #333;
            color: #fff;
            border: none;
            border-radius: 0;
            padding: 8px 10px;
            font-size: 12px;
            cursor: pointer;
        }
        .btn-dup:hover {
            background: #444;
        }
        .builder-day.collapsed .builder-table,
        .builder-day.collapsed .btn-primary-sm {
            display: none;
        }
        .btn-icon {
            background: #2b2b2b;
            color: #ddd;
            border: 1px solid #3a3a3a;
            width: 32px;
            height: 32px;
            border-radius: 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }
        .btn-icon:hover {
            background: #3a3a3a;
            color: #fff;
        }
        .action-buttons {
            display: flex;
            gap: 8px;
            justify-content: flex-end;
            align-items: center;
        }
        .builder-table td.actions-cell {
            width: 96px;
        }
        .swal2-actions .modal-btn-confirm {
            background: #7c6cf4 !important;
            color: #fff !important;
            border-radius: 0 !important;
            padding: 8px 16px !important;
            box-shadow: 0 6px 14px rgba(124,108,244,0.25);
        }
        .swal2-actions .modal-btn-cancel {
            background: #6b7280 !important;
            color: #fff !important;
            border-radius: 0 !important;
            padding: 8px 16px !important;
        }
        .btn-add-ex {
            background: #222;
            color: #ccc;
            border: 1px dashed #444;
            width: 100%;
            padding: 8px;
            margin-top: 10px;
            cursor: pointer;
            font-size: 12px;
        }
        .btn-add-ex:hover { background: #333; color: #fff; }
        .btn-remove {
            background: none;
            border: none;
            color: #666;
            cursor: pointer;
            font-size: 14px;
        }
        .btn-remove:hover { color: #ef4444; }
    </style>
</head>
<body>

<div class="dashboard-container">
    <header>
        <div>
            <h1>PANEL DE CONTROL</h1>
            <div class="subtitle">Administración & Coaching</div>
            <div class="subtitle" style="margin-top:4px;">
                Entorno actual:
                <?php if ($currentEnv === 'production'): ?>
                    <span class="badge badge-red">PRODUCCIÓN</span>
                <?php else: ?>
                    <span class="badge badge-green"><?= htmlspecialchars(strtoupper($currentEnv)) ?></span>
                <?php endif; ?>
            </div>
        </div>
        <a href="/public/pages/user/perfil.html" class="btn-back">
            <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
            Regresar
        </a>
    </header>

    <?php if($message || $error): ?>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const msg = <?= json_encode($message) ?>;
            const err = <?= json_encode($error) ?>;
            
            if(msg) {
                Swal.fire({
                    icon: 'success',
                    title: '¡Éxito!',
                    text: msg,
                    background: '#1a1a1a',
                    color: '#fff',
                    confirmButtonColor: '#fdb931',
                    timer: 3000,
                    timerProgressBar: true
                });
            }
            if(err) {
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: err,
                    background: '#1a1a1a',
                    color: '#fff',
                    confirmButtonColor: '#ef4444'
                });
            }
        });
    </script>
    <?php endif; ?>

    <!-- MAIN NAV -->
    <div class="main-nav">
        <div class="nav-card active" onclick="switchMainView('clients', this)">
            <h3>Gestión de Clientes</h3>
            <p>Rutinas, Espacios Personales, Progreso</p>
        </div>
        <div class="nav-card" onclick="switchMainView('templates', this)">
            <h3>Plantillas de Rutinas</h3>
            <p>Crear, Editar y Asignar</p>
        </div>
        <div class="nav-card" onclick="switchMainView('tecnicas', this)">
            <h3>Técnicas de Ejercicios</h3>
            <p>Biblioteca Central</p>
        </div>
    </div>

    <!-- DASHBOARD VIEW REMOVED (centralizado en Gestión Administrativa) -->

    <!-- CLIENTS VIEW -->
    <div id="clients-view" class="view-container active">
        <div class="clients-grid" id="clients-grid-container">
            <div class="empty-state">Cargando clientes...</div>
        </div>
    </div>

    <!-- TEMPLATES VIEW -->
    <div id="templates-view" class="view-container">
        <div style="margin-bottom: 20px; text-align: right;">
            <button class="btn-primary-sm" onclick="openCreateTemplate()">+ NUEVA PLANTILLA</button>
        </div>
        
        <div class="clients-grid" id="templates-grid-container">
            <div class="empty-state">Cargando plantillas...</div>
        </div>
    </div>

    <div id="tecnicas-view" class="view-container">
        <div style="margin-bottom: 20px; text-align: right;">
            <button class="btn-primary-sm" id="btnNewTechnique">+ NUEVA TÉCNICA</button>
        </div>
        <div class="client-card" style="margin-bottom:20px;">
            <div class="form-group">
                <label>Nombre del ejercicio</label>
                <input type="text" id="techNombre" list="techNames" placeholder="Ej: Sentadilla Baja">
                <datalist id="techNames"></datalist>
            </div>
            <div class="form-group">
                <label>Slug</label>
                <input type="text" id="techSlug" placeholder="sentadilla-baja">
            </div>
            <div class="form-group">
                <label>URL de YouTube (o ID)</label>
                <input type="text" id="techYoutubeUrl" placeholder="https://youtu.be/ID o ID">
                <input type="hidden" id="techYoutubeId">
            </div>
            <div class="form-group" id="techPreviewWrap" style="display:none; max-width: 260px;">
                <label>Vista previa</label>
                <img id="techPreviewImg" src="" alt="" style="width:100%; height:auto; border:1px solid #222; border-radius:4px; display:block;">
            </div>
            <div class="form-group">
                <label>Descripción</label>
                <textarea id="techDescripcion" rows="3"></textarea>
            </div>
            <div class="form-group">
                <label>Puntos clave (una por línea)</label>
                <textarea id="techPuntosClave" rows="3"></textarea>
            </div>
            <div class="form-group">
                <label>Errores comunes (una por línea)</label>
                <textarea id="techErroresComunes" rows="3"></textarea>
            </div>
            <div class="modal-actions">
                <button class="btn-primary-sm" id="btnSaveTechnique">Guardar técnica</button>
            </div>
        </div>
        <div class="clients-grid" id="techniquesList"></div>
        <div class="empty-state" id="techniquesEmpty" style="display:none;">Sin técnicas aún.</div>
    </div>
    <div id="forbidden-view" class="view-container">
        <div class="empty-state" style="text-align:center; padding:24px; background:#111; border:1px solid #222;">
            <h3 style="font-family:'Anton', sans-serif; color:#fdb931; letter-spacing:1px; margin:0 0 8px;">403 — Acceso denegado</h3>
            <p style="color:#aaa; margin:0 0 16px;">Tu cuenta COACH está activa, pero aún no tiene permisos para esta vista.</p>
            <a href="../perfil.html" class="btn-full" style="max-width:240px; margin:0 auto; display:inline-block;">Volver a Mi Perfil</a>
        </div>
    </div>

    <!-- ADMIN MANAGEMENT VIEW -->
    <?php if(isset($user['rol']) && $user['rol'] === 'admin'): ?>
    <div id="adminmgmt-view" class="view-container">
        <div class="adminmgmt-nav" id="adminmgmtNav" style="display:grid;grid-template-columns:repeat(2,1fr);gap:16px;">
            <button class="adminmgmt-btn active" onclick="openAdminMgmt('dashboard')">
                <div class="btn-title">DASHBOARD</div>
                <div class="btn-subtitle">Crecimiento de usuarios e ingresos</div>
            </button>
            <button class="adminmgmt-btn" onclick="openAdminMgmt('settings')">
                <div class="btn-title">AJUSTES & BASE DE DATOS</div>
                <div class="btn-subtitle">Usuarios, Suscripciones, Pagos, Comentarios, Planes, Logros y Herramientas</div>
            </button>
        </div>
        
        <div id="adminmgmt-dashboard" class="mgmt-section" style="display:block;">
        <div class="stat-grid">
            <div class="stat-card stat-accent">
                <h3>Ingresos (Mes Actual)</h3>
                <div class="stat-value">$<?= number_format($monthlyIncome, 2) ?></div>
            </div>
            <div class="stat-card stat-neutral">
                <h3>Usuarios Activos</h3>
                <div class="stat-value"><?= $activeUsersCount ?></div>
            </div>
            <div class="stat-card stat-success">
                <h3>Suscripciones Activas</h3>
                <div class="stat-value"><?= $activeSubsCount ?></div>
            </div>
        </div>
        <div class="chart-grid">
             <div class="chart-card">
                <h3>Crecimiento de Usuarios</h3>
                <canvas id="userGrowthChart"></canvas>
                <table>
                    <thead>
                        <tr>
                            <th style="text-align:left;">Mes</th>
                            <th style="text-align:right;">Nuevos usuarios</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($growthTable)): ?>
                            <?php foreach ($growthTable as $row): ?>
                                <tr>
                                    <td><?= htmlspecialchars($row['month']) ?></td>
                                    <td style="text-align:right;"><?= (int)$row['value'] ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="2" style="text-align:center; color:#666;">Sin datos de crecimiento aún.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="chart-card">
                <h3>Ingresos (Últimos 6 Meses)</h3>
                <canvas id="revenueChart"></canvas>
                <table>
                    <thead>
                        <tr>
                            <th style="text-align:left;">Mes</th>
                            <th style="text-align:right;">Ingresos</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($revenueTable)): ?>
                            <?php foreach ($revenueTable as $row): ?>
                                <tr>
                                    <td><?= htmlspecialchars($row['month']) ?></td>
                                    <td style="text-align:right;">$<?= number_format((float)$row['value'], 2) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="2" style="text-align:center; color:#666;">Sin ingresos registrados aún.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        </div>
        
        <div id="adminmgmt-settings" class="mgmt-section" style="display:none;">
        <div class="tabs">
            <button class="tab-btn active" onclick="openTab('usuarios')">Usuarios (BD)</button>
            <button class="tab-btn" onclick="openTab('suscripciones')">Suscripciones</button>
            <button class="tab-btn" onclick="openTab('pagos')">Pagos</button>
            <button class="tab-btn" onclick="openTab('comentarios')">Comentarios</button>
            <button class="tab-btn" onclick="openTab('planes')">Planes</button>
            <button class="tab-btn" onclick="openTab('logros')">Logros</button>
            <button class="tab-btn" onclick="openTab('herramientas')">Herramientas</button>
        </div>

        <div id="globalSearchWrap" style="margin-bottom: 20px;">
            <input type="text" id="globalSearch" placeholder="🔍 Buscar en la tabla actual..." onkeyup="filterActiveTable()" 
                   style="width: 100%; max-width: 400px; background: #111; border: 1px solid #333; color: white; padding: 10px; border-radius: 4px;">
        </div>

        <!-- USUARIOS -->
        <div id="usuarios" class="section active">
            <form id="filter-users-form" onsubmit="return false;" style="margin-bottom: 15px; display: flex; flex-wrap: wrap; gap: 10px; align-items: center;">
                <select id="user_role_filter" name="user_role" style="background:#111; border:1px solid #333; color:#fff; padding:8px; border-radius:4px;">
                    <option value="">Todos los roles</option>
                    <option value="user">Usuarios</option>
                    <option value="admin">Admins</option>
                    <option value="coach">Coaches</option>
                </select>
                <select id="user_status_filter" name="user_status" style="background:#111; border:1px solid #333; color:#fff; padding:8px; border-radius:4px;">
                    <option value="">Todos los estados</option>
                    <option value="activo">Activos</option>
                    <option value="inactivo">Inactivos</option>
                    <option value="banned">Baneados</option>
                </select>
                <button type="button" class="btn-primary-sm" onclick="loadSection('users', true)">Aplicar filtros</button>
            </form>
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Nombre</th>
                            <th>Email</th>
                            <th>Rol</th>
                            <th>Estado de cuenta</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="table-users-body"></tbody>
                </table>
            </div>
        </div>

        <!-- SUSCRIPCIONES -->
        <div id="suscripciones" class="section">
            <form id="filter-subs-form" onsubmit="return false;" style="margin-bottom: 15px; display: flex; flex-wrap: wrap; gap: 10px; align-items: center;">
                <select id="sub_status_filter" name="sub_status" style="background:#111; border:1px solid #333; color:#fff; padding:8px; border-radius:4px;">
                    <option value="">Todas las suscripciones</option>
                    <option value="activa">Activas</option>
                    <option value="cancelada">Canceladas</option>
                    <option value="vencida">Vencidas</option>
                </select>
                <button type="button" class="btn-primary-sm" onclick="loadSection('subs', true)">Aplicar filtros</button>
            </form>
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Usuario</th>
                            <th>Plan</th>
                            <th>Estado</th>
                            <th>Fin</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="table-subs-body"></tbody>
                </table>
            </div>
        </div>

        <!-- PAGOS -->
        <div id="pagos" class="section">
            <form id="filter-payments-form" onsubmit="return false;" style="margin-bottom: 15px; display: flex; flex-wrap: wrap; gap: 10px; align-items: center;">
                <select id="payment_status_filter" name="payment_status" style="background:#111; border:1px solid #333; color:#fff; padding:8px; border-radius:4px;">
                    <option value="">Todos los pagos</option>
                    <option value="exitoso">Exitosos</option>
                    <option value="pendiente">Pendientes</option>
                    <option value="fallido">Fallidos</option>
                </select>
                <button type="button" class="btn-primary-sm" onclick="loadSection('payments', true)">Aplicar filtros</button>
            </form>
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Usuario</th>
                            <th>Monto</th>
                            <th>Proveedor</th>
                            <th>Estado</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="table-payments-body"></tbody>
                </table>
            </div>
        </div>

        <!-- COMENTARIOS -->
        <div id="comentarios" class="section">
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Autor</th>
                            <th>Contenido</th>
                            <th>Fecha</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="table-comments-body"></tbody>
                </table>
            </div>
        </div>

        <!-- PLANES -->
        <div id="planes" class="section">
            <div style="margin-bottom: 20px; text-align: right;">
                <button class="btn-primary-sm" onclick="openCreatePlan()">+ NUEVO PLAN</button>
            </div>
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Nombre</th>
                            <th>Precio</th>
                            <th>Días</th>
                            <th>Activo</th>
                            <th>Stripe ID</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="table-plans-body"></tbody>
                </table>
            </div>
        </div>

        <!-- RUTINAS -->
        <div id="rutinas" class="section">
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Usuario</th>
                            <th>Coach</th>
                            <th>Nombre</th>
                            <th>Fecha</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="table-routines-body"></tbody>
                </table>
            </div>
        </div>

        <!-- LOGROS -->
        <div id="logros" class="section">
            <div style="margin-bottom: 12px; display:flex; gap:8px; flex-wrap:wrap;">
                <button class="action-btn" onclick="reseedAchievementsCatalog()" title="Resembrar catálogo">🔁 <span class="action-label">Resembrar catálogo</span></button>
            </div>
            <div style="display:flex; flex-wrap:wrap; align-items:center; gap:8px; border:1px solid #333; background:#111; padding:10px; margin-bottom:12px;">
                <div style="color:#ccc; font-size:12px; text-transform:uppercase; letter-spacing:.5px;">Mapa de XP por rareza:</div>
                <span class="badge badge-gray">Common · 10 XP</span>
                <span class="badge badge-green">Rare · 25 XP</span>
                <span class="badge badge-yellow">Epic · 60 XP</span>
                <span class="badge" style="background: rgba(168,85,247,0.15); color:#a855f7; border: 1px solid rgba(168,85,247,0.30);">Legendary · 150 XP</span>
                <button class="action-btn" onclick="openXPInfo()" title="Más información">ℹ️ <span class="action-label">Cómo funciona</span></button>
                <div style="width:100%; color:#aaa; font-size:12px; margin-top:6px;">
                    Nota: la rareza define el XP, no la categoría. Un logro de Disciplina o Progreso puede ser Common, Rare, Epic o Legendary según su dificultad/impacto.
                </div>
            </div>
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Título</th>
                            <th>Categoría</th>
                            <th>Rareza</th>
                            <th>Oculto</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="table-achievements-body"></tbody>
                </table>
            </div>
        </div>

        <!-- BITACORA -->
        <div id="bitacora" class="section">
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Usuario</th>
                            <th>Título</th>
                            <th>Fecha</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="table-bitacora-body"></tbody>
                </table>
            </div>
        </div>

        <!-- PESO -->
        <div id="peso" class="section">
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Usuario</th>
                            <th>Peso</th>
                            <th>Unidad</th>
                            <th>Fecha</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="table-weights-body"></tbody>
                </table>
            </div>
        </div>

        <!-- FOTOS -->
        <div id="fotos" class="section">
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Usuario</th>
                            <th>Fotos</th>
                            <th>Fecha</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="table-photos-body">
                        <?php foreach($photos as $ph): ?>
                        <tr>
                            <td class="mono">#<?= $ph['id_progreso'] ?></td>
                            <td><?= htmlspecialchars($ph['email'] ?? 'N/A') ?></td>
                            <td>
                                <?php $hasAny = !empty($ph['foto_frente']) || !empty($ph['foto_espalda']) || !empty($ph['foto_perfil_der']) || !empty($ph['foto_perfil_izq']); ?>
                                <?php if ($hasAny): ?>
                                    <a href="pages/user/proceso.html?userId=<?= (int)$ph['id_usuario'] ?>&t=<?= time() ?>" class="btn-view" title="Ir a Fotos de Progreso del Usuario" style="display:inline-flex; align-items:center; gap:6px; background:#111; border:1px solid #333; color:#eee; padding:6px 10px; font-size:12px; border-radius:4px; text-decoration:none;">
                                        <span>👁️</span><span>FOTOS PROGRESO</span>
                                    </a>
                                <?php else: ?>
                                    <span style="color:#888;">Sin fotos</span>
                                <?php endif; ?>
                            </td>
                            <td class="mono"><?= $ph['fecha'] ?></td>
                            <td>
                                <div class="btn-action-group">
                                <button class="btn-icon delete" onclick="confirmDelete('delete_photo', <?= $ph['id_progreso'] ?>, <?= json_encode($ph['email'] ?? ('Progreso #' . $ph['id_progreso'])) ?>, this)" title="Eliminar">🗑️</button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div id="herramientas" class="section">
            <?php if ($diagnosticOutput): ?>
                <?= $diagnosticOutput ?>
            <?php endif; ?>
            <div style="background: #111; padding: 20px; border: 1px solid #333; margin-bottom: 20px;">
                <h3 style="color: #fff; margin-top: 0;">Diagnóstico de Sistema</h3>
                <p style="color: #888; font-size: 13px; margin-bottom: 15px;">
                    Prueba rápida de carpetas críticas y permisos de escritura. Úsalo cuando fallen subidas de archivos o tras mover el proyecto de servidor.
                </p>
                <form method="POST">
                    <input type="hidden" name="action" value="diagnose_system">
                    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                    <input type="hidden" name="redirect_view" value="adminmgmt">
                    <input type="hidden" name="redirect_tab" value="herramientas">
                    <button type="submit" class="btn-primary-sm" style="background: #3b82f6; color: #fff;">EJECUTAR DIAGNÓSTICO</button>
                </form>
            </div>
        </div>
        </div>
        
        </div>
    </div>
    <?php endif; ?>

<script>
    const CSRF_TOKEN = '<?= csrf_token() ?>';

    // --- LAZY LOADING SYSTEM ---
    const SECTIONS_LOADED = {};

    function mapTabToSection(tabName) {
        switch(tabName) {
            case 'usuarios': return 'users';
            case 'suscripciones': return 'subs';
            case 'pagos': return 'payments';
            case 'comentarios': return 'comments';
            case 'planes': return 'plans';
            case 'rutinas': return 'routines';
            case 'logros': return 'achievements';
            case 'bitacora': return 'bitacora';
            case 'peso': return 'weights';
            case 'fotos': return 'photos';
            default: return null;
        }
    }

    // NEW: Function to filter the currently active table in the client side
    function filterActiveTable() {
        const input = document.getElementById('globalSearch');
        if (!input) return;
        const filter = input.value.toLowerCase();
        
        // Find which tab is active
        const activeTab = document.querySelector('.tab-btn.active');
        if (!activeTab) return;
        
        // Find the active section based on tab text or onclick
        let sectionId = '';
        const onclick = activeTab.getAttribute('onclick') || '';
        if (onclick.includes("'usuarios'")) sectionId = 'table-users-body';
        else if (onclick.includes("'suscripciones'")) sectionId = 'table-subs-body';
        else if (onclick.includes("'pagos'")) sectionId = 'table-payments-body';
        else if (onclick.includes("'comentarios'")) sectionId = 'table-comments-body';
        else if (onclick.includes("'planes'")) sectionId = 'table-plans-body';
        else if (onclick.includes("'rutinas'")) sectionId = 'table-routines-body';
        else if (onclick.includes("'logros'")) sectionId = 'table-achievements-body';
        else if (onclick.includes("'bitacora'")) sectionId = 'table-bitacora-body';
        else if (onclick.includes("'peso'")) sectionId = 'table-weights-body';
        else if (onclick.includes("'fotos'")) sectionId = 'table-photos-body';
        else if (onclick.includes("'herramientas'")) return; // No table here

        const tbody = document.getElementById(sectionId);
        if (!tbody) return;
        
        const rows = tbody.getElementsByTagName('tr');
        for (let i = 0; i < rows.length; i++) {
            const row = rows[i];
            // Skip empty state rows or header rows if any inside body
            if (row.classList.contains('empty-state')) continue;
            
            const text = row.textContent || row.innerText;
            if (text.toLowerCase().indexOf(filter) > -1) {
                row.style.display = "";
            } else {
                row.style.display = "none";
            }
        }
    }

    async function loadSection(section, force = false) {
        if (!section) return;
        if (!force && SECTIONS_LOADED[section]) return;

        const containerId = getContainerIdForSection(section);
        const container = document.getElementById(containerId);
        
        // Loading UI
        if (container) {
            if (section === 'clients' || section === 'routineTemplates') {
                container.innerHTML = '<div class="empty-state">Cargando datos...</div>';
            } else {
                container.innerHTML = '<tr><td colspan="10" class="empty-state">Cargando datos...</td></tr>';
            }
        }

        // Build URL
        let url = 'admin_db.php?ajax_section=' + section;
        if (section === 'subs') {
            const f = document.getElementById('sub_status_filter');
            if (f) url += '&sub_status=' + f.value;
        }
        if (section === 'payments') {
            const f = document.getElementById('payment_status_filter');
            if (f) url += '&payment_status=' + f.value;
        }
        if (section === 'users') {
             // If we had filters for users, add here
             const roleFilter = document.getElementById('user_role_filter');
             const statusFilter = document.getElementById('user_status_filter');
             if (roleFilter) url += '&user_role=' + roleFilter.value;
             if (statusFilter) url += '&user_status=' + statusFilter.value;
        }

        try {
            const res = await fetch(url);
            const json = await res.json();
            if (json.success) {
                renderSectionData(section, json.data);
                SECTIONS_LOADED[section] = true;
            } else {
                if (container) container.innerHTML = '<tr><td colspan="10" class="empty-state" style="color:#ef4444">Error: ' + (json.error||'Unknown') + '</td></tr>';
            }
        } catch (e) {
            console.error(e);
            if (container) container.innerHTML = '<tr><td colspan="10" class="empty-state" style="color:#ef4444">Error de conexión</td></tr>';
        }
    }

    function getContainerIdForSection(section) {
        switch(section) {
            case 'users': return 'table-users-body';
            case 'clients': return 'clients-grid-container';
            case 'subs': return 'table-subs-body';
            case 'payments': return 'table-payments-body';
            case 'comments': return 'table-comments-body';
            case 'plans': return 'table-plans-body';
            case 'routines': return 'table-routines-body';
            case 'routineTemplates': return 'templates-grid-container';
            case 'achievements': return 'table-achievements-body';
            case 'bitacora': return 'table-bitacora-body';
            case 'weights': return 'table-weights-body';
            case 'photos': return 'table-photos-body';
            default: return null;
        }
    }

    function renderSectionData(section, data) {
        const containerId = getContainerIdForSection(section);
        const container = document.getElementById(containerId);
        if (!container) return;

        let html = '';
        if (!data || data.length === 0) {
            html = (section === 'clients' || section === 'routineTemplates') 
                ? '<div class="empty-state">No se encontraron registros.</div>'
                : '<tr><td colspan="10" class="empty-state">No se encontraron registros.</td></tr>';
            container.innerHTML = html;
            return;
        }

        if (section === 'clients') {
            // Render Clients Grid
            data.forEach(u => {
                // Show only regular users, hide admins and coaches
                const role = (u.rol || '').toLowerCase();
                if (role === 'admin' || role === 'coach') return;
                
                html += `
                <div class="client-card">
                    <div class="client-header">
                        <div class="client-info">
                            <h3>${escapeHtml(u.nombre)}</h3>
                            <p>${escapeHtml(u.email)}</p>
                            <div style="margin-top: 8px; display: flex; gap: 5px;">
                                ${renderStatusBadge(u.rol)}
                                ${renderStatusBadge(u.account_status)}
                                ${u.plan_nombre ? `<span class="badge badge-green">${escapeHtml(u.plan_nombre)}</span>` : '<span class="badge badge-gray">Sin Plan</span>'}
                            </div>
                        </div>
                        <div class="client-avatar">
                            ${(u.nombre || '?').substring(0,1).toUpperCase()}
                        </div>
                    </div>
                    <div class="client-actions">
                        <a href="../espacio.html?userId=${u.id_usuario}" class="btn-full" title="Ver Espacio Personal">Ver Espacio</a>
                    </div>
                </div>`;
            });
            container.innerHTML = html;
            return;
        }

        if (section === 'routineTemplates') {
            data.forEach(tpl => {
                html += `
                <div class="client-card template-card">
                    <div class="client-header">
                        <div class="client-info">
                            <h3>${escapeHtml(tpl.nombre)}</h3>
                            <p>${escapeHtml(tpl.descripcion || 'Sin descripción')}</p>
                        </div>
                        <div class="client-avatar" style="background: #222; border-color: var(--accent); color: var(--accent);">📝</div>
                    </div>
                    <div class="client-actions">
                        <button class="btn-full" onclick='openAssignTemplate(${JSON.stringify(tpl)})'>ASIGNAR A USUARIO</button>
                        <button class="btn-outline" onclick='openEditTemplate(${JSON.stringify(tpl)})' title="Editar">✏️</button>
                        <button class="btn-outline btn-delete-template" data-template-id="${tpl.id_plantilla}" data-template-label="${escapeHtml(tpl.nombre)}" title="Eliminar">🗑️</button>
                    </div>
                </div>`;
            });
            container.innerHTML = html;
            return;
        }

        // Render Tables
        data.forEach(row => {
            html += '<tr>';
            if (section === 'users') {
                html += `
                    <td class="mono">#${row.id_usuario}</td>
                    <td>${escapeHtml(row.nombre)}</td>
                    <td>${escapeHtml(row.email)}</td>
                    <td>${renderStatusBadge(row.rol)}</td>
                    <td>${renderStatusBadge(row.account_status)}</td>
                    <td>
                        <div class="btn-action-group">
                            <button class="btn-icon" onclick='openEditUser(${JSON.stringify(row)})' title="Editar">✏️</button>
                            ${(row.rol !== 'admin') ? `<button class="btn-icon delete" onclick="confirmDelete('delete_user', ${row.id_usuario}, '${escapeHtml(row.email)}', this)" title="Eliminar">🗑️</button>` : ''}
                        </div>
                    </td>`;
            } else if (section === 'subs') {
                html += `
                    <td class="mono">#${row.id_suscripcion}</td>
                    <td>${escapeHtml(row.email)}</td>
                    <td>${escapeHtml(row.plan_nombre || 'N/A')}</td>
                    <td>${renderStatusBadge(row.estado)}</td>
                    <td class="mono">${(row.fecha_fin || '').split(' ')[0]}</td>
                    <td>
                        <div class="btn-action-group">
                            <button class="btn-icon" onclick='openEditSub(${JSON.stringify(row)})' title="Editar">✏️</button>
                            <button class="btn-icon delete" onclick="confirmDelete('delete_sub', ${row.id_suscripcion}, '${escapeHtml(row.email)}', this)" title="Eliminar">🗑️</button>
                        </div>
                    </td>`;
            } else if (section === 'payments') {
                html += `
                    <td class="mono">#${row.id_pago}</td>
                    <td>${escapeHtml(row.email)}</td>
                    <td>$${parseFloat(row.monto).toFixed(2)} ${row.moneda}</td>
                    <td>${escapeHtml(row.proveedor)}</td>
                    <td>${renderStatusBadge(row.estado)}</td>
                    <td>
                        <div class="btn-action-group">
                            <button class="btn-icon" onclick='openEditPayment(${JSON.stringify(row)})' title="Editar">✏️</button>
                            <button class="btn-icon delete" onclick="confirmDelete('delete_payment', ${row.id_pago}, '${escapeHtml(row.email)}', this)" title="Eliminar">🗑️</button>
                        </div>
                    </td>`;
            } else if (section === 'comments') {
                html += `
                    <td class="mono">#${row.id_comentario}</td>
                    <td>${escapeHtml(row.autor)}</td>
                    <td>${escapeHtml((row.contenido || '').substring(0,50))}...</td>
                    <td class="mono">${row.fecha_creacion}</td>
                    <td>
                        <div class="btn-action-group">
                            <button class="btn-icon" onclick='openViewComment(${JSON.stringify(row)})' title="Ver">👁️</button>
                            <button class="btn-icon delete" onclick="confirmDelete('delete_comment', ${row.id_comentario}, 'Comentario...', this)" title="Eliminar">🗑️</button>
                        </div>
                    </td>`;
            } else if (section === 'plans') {
                html += `
                    <td class="mono">#${row.id_plan}</td>
                    <td>${escapeHtml(row.nombre)}</td>
                    <td>$${parseFloat(row.precio).toFixed(2)}</td>
                    <td>${row.duracion_dias}</td>
                    <td>${renderStatusBadge(row.activo)}</td>
                    <td class="mono">${escapeHtml(row.stripe_price_id || '-')}</td>
                    <td>
                        <div class="btn-action-group">
                            <button class="btn-icon" onclick='openEditPlan(${JSON.stringify(row)})' title="Editar">✏️</button>
                            <button class="btn-icon delete" onclick="confirmDelete('delete_plan', ${row.id_plan}, '${escapeHtml(row.nombre)}', this)" title="Eliminar">🗑️</button>
                        </div>
                    </td>`;
            } else if (section === 'routines') {
                html += `
                    <td class="mono">#${row.id_rutina}</td>
                    <td>${escapeHtml(row.usuario_email || 'N/A')}</td>
                    <td>${escapeHtml(row.coach_email || 'N/A')}</td>
                    <td>${escapeHtml(row.nombre)}</td>
                    <td class="mono">${row.fecha_creacion}</td>
                    <td>
                        <div class="btn-action-group">
                            <a href="../rutinas.html?userId=${row.id_usuario}" class="btn-icon" title="Ver en Editor">👁️</a>
                            <button class="btn-icon delete" onclick="confirmDelete('delete_routine', ${row.id_rutina}, '${escapeHtml(row.nombre)}', this)" title="Eliminar">🗑️</button>
                        </div>
                    </td>`;
            } else if (section === 'bitacora') {
                html += `
                    <td class="mono">#${row.id_log}</td>
                    <td>${escapeHtml(row.email || 'N/A')}</td>
                    <td>${escapeHtml(row.titulo)}</td>
                    <td class="mono">${row.fecha}</td>
                    <td>
                        <div class="btn-action-group">
                            <button class="btn-icon delete" onclick="confirmDelete('delete_bitacora', ${row.id_log}, '${escapeHtml(row.titulo)}', this)" title="Eliminar">🗑️</button>
                        </div>
                    </td>`;
            } else if (section === 'weights') {
                html += `
                    <td class="mono">#${row.id_peso}</td>
                    <td>${escapeHtml(row.email || 'N/A')}</td>
                    <td>${escapeHtml(row.peso)}</td>
                    <td>${escapeHtml(row.unidad)}</td>
                    <td class="mono">${row.fecha}</td>
                    <td>
                        <div class="btn-action-group">
                            <button class="btn-icon delete" onclick="confirmDelete('delete_weight', ${row.id_peso}, '${escapeHtml(row.email)}', this)" title="Eliminar">🗑️</button>
                        </div>
                    </td>`;
            } else if (section === 'photos') {
                 const hasAny = (row.foto_frente || row.foto_espalda || row.foto_perfil_der || row.foto_perfil_izq);
                 html += `
                     <td class="mono">#${row.id_progreso}</td>
                     <td>${escapeHtml(row.email || 'N/A')}</td>
                     <td>
                         ${hasAny ? `<a href="pages/user/proceso.html?userId=${row.id_usuario}&t=${Date.now()}" class="btn-view" title="Ir a Fotos de Progreso del Usuario" style="display:inline-flex; align-items:center; gap:6px; background:#111; border:1px solid #333; color:#eee; padding:6px 10px; font-size:12px; border-radius:4px; text-decoration:none;"><span>👁️</span><span>FOTOS PROGRESO</span></a>` : '<span style="color:#888;">Sin fotos</span>'}
                     </td>
                     <td class="mono">${row.fecha}</td>
                     <td>
                         <div class="btn-action-group">
                             <button class="btn-icon delete" onclick="confirmDelete('delete_photo', ${row.id_progreso}, '${escapeHtml(row.email || ('Progreso #' + row.id_progreso))}', this)" title="Eliminar">🗑️</button>
                         </div>
                     </td>`;
            }
            html += '</tr>';
        });

        // Special case for Achievements (Grouping)
        if (section === 'achievements') {
            // Rebuild grouped HTML
            html = '';
            const byCat = {};
            data.forEach(c => {
                let cat = c.category || 'Otros';
                if (!byCat[cat]) byCat[cat] = [];
                byCat[cat].push(c);
            });
            Object.keys(byCat).sort().forEach(cat => {
                html += `<tr><td colspan="6" style="background:#121212; color:#fdb931; font-family:'Anton',sans-serif; text-transform:uppercase; letter-spacing:1px;">${escapeHtml(cat)}</td></tr>`;
                byCat[cat].forEach(c => {
                    html += `<tr>
                        <td class="mono">${escapeHtml(c.id)}</td>
                        <td>${escapeHtml(c.title)}</td>
                        <td>${escapeHtml(c.category)}</td>
                        <td class="mono">${escapeHtml(c.rarity)}</td>
                        <td class="mono">${(c.hidden == 1) ? 'Sí' : 'No'}</td>
                        <td>
                            <div class="btn-action-group">
                                <button class="btn-icon" onclick="viewAchievementUsers('${escapeHtml(c.id)}','${escapeHtml(c.title)}')" title="Ver usuarios">👥</button>
                                <button class="btn-icon" onclick="copyAchievementId('${escapeHtml(c.id)}')" title="Copiar ID">📋</button>
                            </div>
                        </td>
                    </tr>`;
                });
            });
        }

        container.innerHTML = html;
    }

    function renderStatusBadge(status) {
        status = String(status || '').toLowerCase();
        if (status === 'activo' || status === 'activa' || status === 'exitoso' || status === 'user' || status === '1') 
            return `<span class="badge badge-green">${status.toUpperCase()}</span>`;
        if (status === 'admin') 
            return `<span class="badge" style="background:rgba(168,85,247,0.15); color:#a855f7; border:1px solid rgba(168,85,247,0.3);">${status.toUpperCase()}</span>`;
        if (status === 'banned' || status === 'cancelada' || status === 'fallido' || status === 'inactivo' || status === '0') 
            return `<span class="badge badge-red">${status.toUpperCase()}</span>`;
        if (status === 'vencida' || status === 'pendiente') 
            return `<span class="badge badge-yellow">${status.toUpperCase()}</span>`;
        
        return `<span class="badge badge-gray">${status.toUpperCase()}</span>`;
    }

    function escapeHtml(text) {
        if (!text) return '';
        return String(text)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }

    // ---------------------------

    // Pass PHP data to JS for charts
    const growthLabels = <?= $growthLabels ?>;
    const growthData = <?= $growthData ?>;
    const revenueLabels = <?= $revenueLabels ?>;
    const revenueData = <?= $revenueData ?>;

    // Chart Config
    Chart.defaults.color = '#888';
    Chart.defaults.borderColor = '#222';
    
    // User Growth Chart (guard if element exists)
    (function(){
        var el = document.getElementById('userGrowthChart');
        if (!el) return;
        new Chart(el, {
            type: 'line',
            data: {
                labels: growthLabels,
                datasets: [{
                    label: 'Nuevos Usuarios',
                    data: growthData,
                    borderColor: '#10b981',
                    backgroundColor: 'rgba(16, 185, 129, 0.1)',
                    fill: true,
                    tension: 0.4
                }]
            },
            options: {
                responsive: true,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, grid: { color: '#222' } }, x: { grid: { display: false } } }
            }
        });
    })();

    // Revenue Chart (guard if element exists)
    (function(){
        var el = document.getElementById('revenueChart');
        if (!el) return;
        new Chart(el, {
            type: 'line',
            data: {
                labels: revenueLabels,
                datasets: [{
                    label: 'Ingresos ($)',
                    data: revenueData,
                    borderColor: '#fdb931',
                    backgroundColor: 'rgba(253, 185, 49, 0.1)',
                    fill: true,
                    tension: 0.4
                }]
            },
            options: {
                responsive: true,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, grid: { color: '#222' } }, x: { grid: { display: false } } }
            }
        });
    })();

    // Tab System
    function openTab(tabName) {
        document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
        document.querySelectorAll('.section').forEach(s => s.classList.remove('active'));
        
        // Find button that calls this tab
        const btns = document.querySelectorAll(`.tab-btn[onclick="openTab('${tabName}')"]`);
        if(btns.length > 0) btns[0].classList.add('active');
        
        document.getElementById(tabName).classList.add('active');
        var gs = document.getElementById('globalSearchWrap');
        if (gs) gs.style.display = (tabName === 'herramientas') ? 'none' : '';

        // Trigger Lazy Load
        const section = mapTabToSection(tabName);
        if (section) loadSection(section);
    }
    const ACH_UNLOCKED = <?= json_encode($achievements) ?>;
    async function reseedAchievementsCatalog() {
        try {
            const res = await fetch('api/logros_usuario.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN, 'Accept': 'application/json' },
                credentials: 'include',
                body: JSON.stringify({ action: 'reseed_catalog' })
            });
            const payload = await res.json();
            if (payload && payload.success) {
                Swal.fire({ toast:true, position:'top-end', icon:'success', title:'Catálogo actualizado', showConfirmButton:false, timer:1400, background:'#1a1a1a', color:'#fff' });
            } else {
                Swal.fire({ icon:'error', title:'Error', text:(payload && (payload.message||payload.error)) ? (payload.message||payload.error) : 'No se pudo actualizar', background:'#1a1a1a', color:'#fff' });
            }
        } catch(e) {
            Swal.fire({ icon:'error', title:'Error de conexión', background:'#1a1a1a', color:'#fff' });
        }
    }
    function copyAchievementId(id) {
        try {
            navigator.clipboard.writeText(String(id||''));
            Swal.fire({ toast:true, position:'top-end', icon:'success', title:'ID copiado', showConfirmButton:false, timer:1200, background:'#1a1a1a', color:'#fff' });
        } catch(e) {
            Swal.fire({ icon:'info', title:'ID', text:String(id||''), background:'#1a1a1a', color:'#fff' });
        }
    }
    async function viewAchievementUsers(id, title) {
        id = String(id||'');
        const list = Array.isArray(ACH_UNLOCKED) ? ACH_UNLOCKED.filter(a => String(a.logro_id||'') === id) : [];
        const count = list.length;
        const emails = list.map(a => String(a.email||'N/A'));
        const unique = Array.from(new Set(emails));
        const html = '<div style="text-align:left;color:#ddd;">'
            + '<div style="margin-bottom:8px;">Logro: <strong>' + (title||id) + '</strong> (' + id + ')</div>'
            + '<div style="margin-bottom:8px;">Usuarios que lo desbloquearon: <strong>' + String(unique.length) + '</strong></div>'
            + '<div style="max-height:300px; overflow:auto; border:1px solid #333; padding:8px;">'
            + (unique.length ? ('<ul style="margin:0; padding-left:18px;">' + unique.map(e => '<li>' + e + '</li>').join('') + '</ul>') : '<em>Sin registros</em>')
            + '</div>'
            + '</div>';
        await Swal.fire({ title:'Usuarios', html: html, background:'#1a1a1a', color:'#fff', confirmButtonText:'Cerrar' });
    }
    async function openXPInfo() {
        const html = '<div style="text-align:left;color:#ddd;">'
            + '<div style="margin-bottom:8px;">El XP se otorga por <strong>rareza</strong> del logro:</div>'
            + '<ul style="margin:0 0 8px 18px;">'
            + '<li>Common: 10 XP</li>'
            + '<li>Rare: 25 XP</li>'
            + '<li>Epic: 60 XP</li>'
            + '<li>Legendary: 150 XP</li>'
            + '</ul>'
            + '<div style="margin-bottom:8px;">La <strong>categoría</strong> (Progreso, Disciplina, Exploración, Especiales, Meta) agrupa el tipo de logro, pero no determina el XP.</div>'
            + '<div>El nivel se calcula con XP acumulado usando la fórmula: <em>xp_needed(n) = 100 + 75*(n−1)</em>.</div>'
            + '</div>';
        await Swal.fire({ title:'XP por rareza', html: html, background:'#1a1a1a', color:'#fff', confirmButtonText:'Cerrar' });
    }
    
    function openAdminMgmt(name) {
        const navBtns = document.querySelectorAll('#adminmgmtNav .adminmgmt-btn');
        navBtns.forEach(b => b.classList.remove('active'));
        
        // Redirection Logic: If 'clients' is clicked, redirect to 'settings' and open 'users' tab
        if (name === 'clients') {
            name = 'settings';
            // Activate clients button
            const btnClients = document.querySelector(`#adminmgmtNav .adminmgmt-btn[onclick="openAdminMgmt('clients')"]`);
            if (btnClients) btnClients.classList.add('active');
            
            // Show settings section
            const sections = ['dashboard','settings'];
            sections.forEach(n => {
                const el = document.getElementById('adminmgmt-' + n);
                if (el) el.style.display = (n === 'settings') ? 'block' : 'none';
            });
            
            // Hide other tabs in settings, only show Users
            document.querySelectorAll('#adminmgmt-settings .tabs .tab-btn').forEach(b => {
                // Check if the button calls openTab('usuarios')
                if (b.getAttribute('onclick') && b.getAttribute('onclick').includes("'usuarios'")) {
                    b.classList.add('active');
                    b.style.display = 'inline-block';
                } else {
                    b.classList.remove('active');
                    b.style.display = 'none';
                }
            });

            // Open the users tab specifically
            openTab('usuarios');
            return;
        }

        const btnSel = document.querySelector(`#adminmgmtNav .adminmgmt-btn[onclick="openAdminMgmt('${name}')"]`);
        if (btnSel) btnSel.classList.add('active');
        
        const sections = ['dashboard','settings'];
        sections.forEach(n => {
            const el = document.getElementById('adminmgmt-' + n);
            if (el) el.style.display = (n === name) ? 'block' : 'none';
        });

        if (name === 'settings') {
            const navBtns = document.querySelectorAll('#adminmgmtNav .adminmgmt-btn');
            navBtns.forEach(b => b.classList.remove('active'));
            const btnSettings = document.querySelector(`#adminmgmtNav .adminmgmt-btn[onclick="openAdminMgmt('settings')"]`);
            if (btnSettings) btnSettings.classList.add('active');

            // Restore all tabs visibility
            document.querySelectorAll('#adminmgmt-settings .tabs .tab-btn').forEach(b => {
                b.style.display = 'inline-block';
            });
            
            const first = document.querySelector('#adminmgmt-settings .tab-btn.active') || document.querySelector('#adminmgmt-settings .tab-btn');
            if (first) {
                first.classList.add('active');
                const onclick = first.getAttribute('onclick');
                if (onclick && onclick.includes('openTab')) {
                    const match = onclick.match(/openTab\('([^']+)'\)/);
                    if (match && match[1]) openTab(match[1]);
                }
            }
        }
    }

    // Main View System
    function switchMainView(viewId, btnElement) {
        document.querySelectorAll('.view-container').forEach(v => v.classList.remove('active'));
        document.querySelectorAll('.nav-card').forEach(n => n.classList.remove('active'));
        
        document.getElementById(viewId + '-view').classList.add('active');
        if(btnElement) btnElement.classList.add('active');

        // Lazy Load for Main Views
        if (viewId === 'clients') loadSection('clients');
        if (viewId === 'templates') loadSection('routineTemplates');
        
        document.querySelectorAll('.main-nav').forEach(function(nav){
            if (nav.id !== 'adminmgmtNav') {
                nav.style.display = (viewId === 'adminmgmt') ? 'none' : 'flex';
            }
        });
        if (viewId === 'tecnicas') {
            if (typeof loadTechniquesLibrary === 'function') {
                loadTechniquesLibrary();
            }
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        const params = new URLSearchParams(window.location.search);
        let viewParam = params.get('view');
        let tabParam = params.get('tab');

        if (!viewParam && window.location.hash === '#herramientas') {
            viewParam = 'adminmgmt';
            if (!tabParam) tabParam = 'herramientas';
        }

        // Default Load if no params
        if (!viewParam) {
            loadSection('clients');
        }

        if (viewParam) {
            const cards = document.querySelectorAll('.nav-card');
            let targetCard = null;
            cards.forEach(card => {
                const onclick = card.getAttribute('onclick') || '';
                if (onclick.indexOf("switchMainView('" + viewParam + "'") !== -1) {
                    targetCard = card;
                }
            });
            if (targetCard) {
                switchMainView(viewParam, targetCard);
            } else {
                document.querySelectorAll('.view-container').forEach(v => v.classList.remove('active'));
                const viewEl = document.getElementById(viewParam + '-view');
                if (viewEl) {
                    viewEl.classList.add('active');
                    if (viewParam === 'adminmgmt') {
                        document.querySelectorAll('.main-nav').forEach(function(nav){
                            if (nav.id !== 'adminmgmtNav') nav.style.display = 'none';
                        });
                    }
                }
            }
        }

        if (viewParam === 'adminmgmt') {
            if (document.getElementById('adminmgmt-view')) {
                if (tabParam) {
                    openAdminMgmt('settings');
                    openTab(tabParam);
                    if (tabParam === 'herramientas') {
                        const toolsSection = document.getElementById('herramientas');
                        if (toolsSection && typeof toolsSection.scrollIntoView === 'function') {
                            toolsSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
                        }
                    }
                } else {
                    openAdminMgmt('dashboard');
                }
            }
        }
    });

    

    document.addEventListener('DOMContentLoaded', function() {
        function hasRole(user, allowedRoles) {
            var r = (user && user.role ? String(user.role) : '').toUpperCase();
            return Array.isArray(allowedRoles) && allowedRoles.indexOf(r) !== -1;
        }
        fetch('me.php', { credentials: 'include' })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (!data || !data.authenticated) return;
                var u = data.user || {};
                if (!hasRole(u, ['ADMIN'])) {
                    var params = new URLSearchParams(window.location.search);
                    var viewParam = params.get('view');
                    if (viewParam === 'adminmgmt') {
                        document.querySelectorAll('.view-container').forEach(function(v){ v.classList.remove('active'); });
                        var forbidden = document.getElementById('forbidden-view');
                        if (forbidden) forbidden.classList.add('active');
                    }
                }
            })
            .catch(function(){});
    });

    document.addEventListener('DOMContentLoaded', function() {
        var CURRENT_ENV = '<?= htmlspecialchars(strtoupper($currentEnv)) ?>';
        document.addEventListener('click', function(e){
            var btn = e.target && typeof e.target.closest === 'function' ? e.target.closest('.btn-delete-template') : null;
            if (!btn) return;
            var id = parseInt(btn.getAttribute('data-template-id') || '0', 10);
            var label = btn.getAttribute('data-template-label') || '';
            if (!id) return;
            confirmDelete(btn);
        });
        const siteBackupForm = document.getElementById('siteBackupForm');
        if (siteBackupForm) {
            siteBackupForm.addEventListener('submit', function(e) {
                e.preventDefault();
                const params = new URLSearchParams();
                params.set('csrf', CSRF_TOKEN);
                params.set('action', 'download_site_backup');
                fetch('admin_db.php', {
                    method: 'POST',
                    credentials: 'include',
                    body: params
                })
                .then(async function(r) {
                    const ct = r.headers.get('Content-Type') || '';
                    if (ct.indexOf('application/zip') !== -1 || ct.indexOf('application/gzip') !== -1 || ct.indexOf('application/x-gzip') !== -1 || ct.indexOf('application/x-tar') !== -1) {
                        const blob = await r.blob();
                        const disp = r.headers.get('Content-Disposition') || '';
                        let filename = 'site_backup.archive';
                        const m = /filename="([^"]+)"/i.exec(disp);
                        if (m && m[1]) filename = m[1];
                        const url = URL.createObjectURL(blob);
                        const a = document.createElement('a');
                        a.href = url;
                        a.download = filename;
                        document.body.appendChild(a);
                        a.click();
                        setTimeout(function() {
                            URL.revokeObjectURL(url);
                            a.remove();
                        }, 1000);
                    } else {
                        if (typeof Swal !== 'undefined') {
                            Swal.fire({
                                icon: 'error',
                                title: 'Error al generar respaldo',
                                text: 'Revisa que ZipArchive esté disponible en el servidor.',
                                background: '#1a1a1a',
                                color: '#fff'
                            });
                        } else {
                            alert('Error al generar respaldo. Verifica el servidor.');
                        }
                    }
                })
                .catch(function() {
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            icon: 'error',
                            title: 'Error de conexión',
                            text: 'No se pudo iniciar la descarga.',
                            background: '#1a1a1a',
                            color: '#fff'
                        });
                    } else {
                        alert('Error de conexión. Intenta de nuevo.');
                    }
                });
            });
        }

        const btnCreate = document.getElementById('btnCreateSiteBackup');
        if (btnCreate) {
            btnCreate.addEventListener('click', function() {
                const params = new URLSearchParams();
                params.set('csrf', CSRF_TOKEN);
                params.set('action', 'create_site_backup');
                fetch('admin_db.php', {
                    method: 'POST',
                    headers: { 'Accept': 'application/json' },
                    credentials: 'include',
                    body: params
                })
                .then(r => r.json())
                .then(res => {
                    if (res && res.success) {
                        if (typeof Swal !== 'undefined') {
                            Swal.fire({
                                icon: 'success',
                                title: 'Respaldo creado',
                                toast: true,
                                position: 'top-end',
                                showConfirmButton: false,
                                timer: 1500,
                                background: '#1a1a1a',
                                color: '#fff'
                            }).then(() => {
                                window.location.href = 'admin_db.php?view=adminmgmt&tab=herramientas';
                            });
                        } else {
                            window.location.href = 'admin_db.php?view=adminmgmt&tab=herramientas';
                        }
                    } else {
                        const msg = (res && res.error) ? res.error : 'Error al crear respaldo.';
                        if (typeof Swal !== 'undefined') {
                            Swal.fire({ icon: 'error', title: 'Error', text: msg, background: '#1a1a1a', color: '#fff' });
                        } else {
                            alert(msg);
                        }
                    }
                })
                .catch(() => {
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo crear el respaldo.', background: '#1a1a1a', color: '#fff' });
                    } else {
                        alert('No se pudo crear el respaldo.');
                    }
                });
            });
        }

        const btnCreateClientsBackup = document.getElementById('btnCreateClientsBackup');
        if (btnCreateClientsBackup) {
            btnCreateClientsBackup.addEventListener('click', function() {
                const params = new URLSearchParams();
                params.set('csrf', CSRF_TOKEN);
                params.set('action', 'create_clients_backup');
                fetch('admin_db.php', {
                    method: 'POST',
                    headers: { 'Accept': 'application/json' },
                    credentials: 'include',
                    body: params
                })
                .then(r => r.json())
                .then(res => {
                    if (res && res.success) {
                        const data = res.data || {};
                        const filename = data.filename || 'clients_backup.sql';
                        const sizeBytes = data.size_bytes || 0;
                        const pathText = data.path || '';
                        const sizeText = (function(b){ if(!b||b<=0) return '0 B'; if(b>=1048576) return (Math.round((b/1048576)*100)/100)+' MB'; if(b>=1024) return (Math.round((b/1024)*100)/100)+' KB'; return b+' B'; })(sizeBytes);
                        const validationOk = data.validation && data.validation.ok === true;
                        const validationText = validationOk ? 'OK' : 'Revisar';
                        if (typeof Swal !== 'undefined') {
                            Swal.fire({
                                title: 'Respaldo de clientes creado',
                                html: `<div style="text-align:left; font-size:13px;">
                                    <div><strong>Archivo:</strong> ${filename}</div>
                                    <div><strong>Tamaño:</strong> ${sizeText}</div>
                                    <div><strong>Ubicación:</strong> ${pathText}</div>
                                    <div><strong>Validación:</strong> ${validationText}</div>
                                </div>`,
                                icon: 'success',
                                showCancelButton: true,
                                confirmButtonText: 'Descargar',
                                cancelButtonText: 'Cerrar',
                                background: '#1a1a1a',
                                color: '#fff'
                            }).then((result) => {
                                if (result.isConfirmed) {
                                    const p = new URLSearchParams();
                                    p.set('csrf', CSRF_TOKEN);
                                    p.set('action', 'download_clients_backup');
                                    p.set('filename', filename);
                                    fetch('admin_db.php', {
                                        method: 'POST',
                                        credentials: 'include',
                                        body: p
                                    })
                                    .then(async function(r) {
                                        const ct = r.headers.get('Content-Type') || '';
                                        if (ct.indexOf('application/sql') !== -1 || ct.indexOf('text/plain') !== -1 || ct.indexOf('application/octet-stream') !== -1) {
                                            const blob = await r.blob();
                                            const disp = r.headers.get('Content-Disposition') || '';
                                            let fname = filename;
                                            const m = /filename="([^"]+)"/i.exec(disp);
                                            if (m && m[1]) fname = m[1];
                                            const url = URL.createObjectURL(blob);
                                            const a = document.createElement('a');
                                            a.href = url;
                                            a.download = fname;
                                            document.body.appendChild(a);
                                            a.click();
                                            setTimeout(function() {
                                                URL.revokeObjectURL(url);
                                                a.remove();
                                            }, 1000);
                                        } else {
                                            if (typeof Swal !== 'undefined') {
                                                Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo descargar el respaldo.', background: '#1a1a1a', color: '#fff' });
                                            } else {
                                                alert('No se pudo descargar el respaldo.');
                                            }
                                        }
                                    });
                                }
                            });
                        } else {
                            alert('Respaldo de clientes creado: ' + filename);
                        }
                    } else {
                        const msg = (res && res.error) ? res.error : 'Error al crear respaldo.';
                        if (typeof Swal !== 'undefined') {
                            Swal.fire({ icon: 'error', title: 'Error', text: msg, background: '#1a1a1a', color: '#fff' });
                        } else {
                            alert(msg);
                        }
                    }
                })
                .catch(() => {
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({ icon: 'error', title: 'Error de conexión', text: 'No se pudo crear el respaldo.', background: '#1a1a1a', color: '#fff' });
                    } else {
                        alert('No se pudo crear el respaldo.');
                    }
                });
            });
        }

        document.querySelectorAll('[data-action="download_site_backup_db"]').forEach(function(btn) {
            btn.addEventListener('click', function() {
                const id = this.getAttribute('data-id');
                const params = new URLSearchParams();
                params.set('csrf', CSRF_TOKEN);
                params.set('action', 'download_site_backup_db');
                params.set('id', String(id));
                fetch('admin_db.php', {
                    method: 'POST',
                    credentials: 'include',
                    body: params
                })
                .then(async function(r) {
                    const ct = r.headers.get('Content-Type') || '';
                    if (ct.indexOf('application/zip') !== -1 || ct.indexOf('application/gzip') !== -1 || ct.indexOf('application/x-gzip') !== -1 || ct.indexOf('application/x-tar') !== -1) {
                        const blob = await r.blob();
                        const disp = r.headers.get('Content-Disposition') || '';
                        let filename = 'site_backup.archive';
                        const m = /filename="([^"]+)"/i.exec(disp);
                        if (m && m[1]) filename = m[1];
                        const url = URL.createObjectURL(blob);
                        const a = document.createElement('a');
                        a.href = url;
                        a.download = filename;
                        document.body.appendChild(a);
                        a.click();
                        setTimeout(function() {
                            URL.revokeObjectURL(url);
                            a.remove();
                        }, 1000);
                    } else {
                        if (typeof Swal !== 'undefined') {
                            Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo descargar el respaldo.', background: '#1a1a1a', color: '#fff' });
                        } else {
                            alert('No se pudo descargar el respaldo.');
                        }
                    }
                });
            });
        });

        document.querySelectorAll('[data-action="restore_site_backup"]').forEach(function(btn) {
            btn.addEventListener('click', function() {
                const id = this.getAttribute('data-id');
                const confirmText = prompt('Para confirmar escribe RESTAURAR');
                if (confirmText !== 'RESTAURAR') return;
                const restoreDb = confirm('¿También restaurar la base de datos desde db/backup.json? Acepta para incluir la base de datos.');
                const params = new URLSearchParams();
                params.set('csrf', CSRF_TOKEN);
                params.set('action', 'restore_site_backup');
                params.set('id', String(id));
                params.set('confirm_key', 'RESTAURAR');
                params.set('restore_db', restoreDb ? '1' : '0');
                fetch('admin_db.php', {
                    method: 'POST',
                    headers: { 'Accept': 'application/json' },
                    credentials: 'include',
                    body: params
                })
                .then(r => r.json())
                .then(res => {
                    if (res && res.success) {
                        if (typeof Swal !== 'undefined') {
                            Swal.fire({
                                icon: 'success',
                                title: 'Sitio restaurado',
                                toast: true,
                                position: 'top-end',
                                showConfirmButton: false,
                                timer: 1600,
                                background: '#1a1a1a',
                                color: '#fff'
                            }).then(() => {
                                window.location.href = 'admin_db.php?view=adminmgmt&tab=herramientas';
                            });
                        } else {
                            window.location.href = 'admin_db.php?view=adminmgmt&tab=herramientas';
                        }
                    } else {
                        const msg = (res && res.error) ? res.error : 'Error al restaurar.';
                        if (typeof Swal !== 'undefined') {
                            Swal.fire({ icon: 'error', title: 'Error', text: msg, background: '#1a1a1a', color: '#fff' });
                        } else {
                            alert(msg);
                        }
                    }
                });
            });
        });

        document.querySelectorAll('[data-action="delete_site_backup_db"]').forEach(function(btn) {
            btn.addEventListener('click', function() {
                const id = this.getAttribute('data-id');
                if (!confirm('¿Eliminar este respaldo interno?')) return;
                const params = new URLSearchParams();
                params.set('csrf', CSRF_TOKEN);
                params.set('action', 'delete_site_backup_db');
                params.set('id', String(id));
                fetch('admin_db.php', {
                    method: 'POST',
                    headers: { 'Accept': 'application/json' },
                    credentials: 'include',
                    body: params
                })
                .then(r => r.json())
                .then(res => {
                    if (res && res.success) {
                        if (typeof Swal !== 'undefined') {
                            Swal.fire({
                                icon: 'success',
                                title: 'Respaldo eliminado',
                                toast: true,
                                position: 'top-end',
                                showConfirmButton: false,
                                timer: 1400,
                                background: '#1a1a1a',
                                color: '#fff'
                            });
                        }
                        const row = btn.closest('tr');
                        if (row) row.remove();
                    } else {
                        const msg = (res && res.error) ? res.error : 'Error al eliminar respaldo.';
                        if (typeof Swal !== 'undefined') {
                            Swal.fire({ icon: 'error', title: 'Error', text: msg, background: '#1a1a1a', color: '#fff' });
                        } else {
                            alert(msg);
                        }
                    }
                });
            });
        });
    });

    // Global Search
    function filterActiveTable() {
        const input = document.getElementById('globalSearch');
        const filter = input.value.toUpperCase();
        const activeSection = document.querySelector('.section.active');
        if(!activeSection) return;
        
        const table = activeSection.querySelector('table');
        if(!table) return;
        
        const tr = table.getElementsByTagName('tr');
        for (let i = 1; i < tr.length; i++) {
            let visible = false;
            const tds = tr[i].getElementsByTagName('td');
            for(let j=0; j<tds.length; j++){
                if(tds[j].textContent.toUpperCase().indexOf(filter) > -1){
                    visible = true;
                    break;
                }
            }
            tr[i].style.display = visible ? '' : 'none';
        }
    }

    // Delete Confirmation
    function confirmDelete(action, id, label, btnEl) {
        if (action && typeof action === 'object' && action.classList) {
            btnEl = action;
            action = 'delete_template';
            id = parseInt(btnEl.dataset.templateId || '0', 10);
            label = btnEl.dataset.templateLabel || '';
        }
        if (action === 'delete_user') {
            var email = (label || '').toString().toLowerCase();
            if (email === 'johanfan.ric@gmail.com') {
                Swal.fire({ icon: 'warning', title: 'Operación bloqueada', text: 'No se puede eliminar la cuenta admin protegida.', background: '#1a1a1a', color: '#fff' });
                return;
            }
        }
        let title = '¿Estás seguro?';
        let text = label ? `Vas a eliminar ${label}.` : 'No podrás revertir esto.';
        if (action === 'delete_user') {
            title = '¿Eliminar usuario?';
            text = label ? `Vas a eliminar al usuario ${label}. Se perderá su acceso y datos asociados.` : 'Esta acción eliminará al usuario y sus datos asociados.';
        } else if (action === 'delete_plan') {
            title = '¿Eliminar plan?';
            text = label ? `Vas a eliminar el plan ${label}. No se podrá seguir contratando.` : 'Esta acción eliminará el plan y no se podrá contratar.';
        } else if (action === 'delete_sub') {
            title = '¿Eliminar suscripción?';
            text = label
                ? `Vas a eliminar la suscripción de ${label}. Se borrará el registro local y el usuario puede perder acceso a su plan.`
                : 'Esta acción eliminará el registro de suscripción en la base de datos. Úsala solo para corregir errores de datos.';
        } else if (action === 'delete_payment') {
            title = '¿Eliminar registro de pago?';
            text = label
                ? `Vas a eliminar el registro de pago asociado a ${label}. Esto no revierte el cobro en la pasarela; solo borra el registro interno.`
                : 'Esta acción eliminará el registro de pago local sin afectar el cobro real.';
        } else if (action === 'delete_comment') {
            title = '¿Eliminar comentario?';
            text = label ? `Vas a eliminar el comentario: ${label}` : 'Esta acción eliminará el comentario.';
        } else if (action === 'delete_routine') {
            title = '¿Eliminar rutina?';
            text = label ? `Vas a eliminar la rutina ${label}.` : 'Esta acción eliminará la rutina asignada.';
        } else if (action === 'delete_stat') {
            title = '¿Eliminar estadística?';
            text = label ? `Vas a eliminar el evento ${label}.` : 'Esta acción eliminará el evento de estadísticas.';
        } else if (action === 'delete_bitacora') {
            title = '¿Eliminar entrada de bitácora?';
            text = label ? `Vas a eliminar la entrada "${label}".` : 'Esta acción eliminará la entrada de bitácora.';
        } else if (action === 'delete_weight') {
            title = '¿Eliminar registro de peso?';
            text = label ? `Vas a eliminar el registro de peso de ${label}.` : 'Esta acción eliminará el registro de peso.';
        } else if (action === 'delete_photo') {
            title = '¿Eliminar fotos de progreso?';
            text = label ? `Vas a eliminar el registro de fotos de ${label}.` : 'Esta acción eliminará el registro de fotos.';
        } else if (action === 'delete_template') {
            title = '¿Eliminar plantilla de rutina?';
            text = label ? `Vas a eliminar la plantilla ${label}. Las asignaciones futuras no estarán disponibles.` : 'Esta acción eliminará la plantilla de rutina.';
        }
        Swal.fire({
            title: title,
            text: text,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#ef4444',
            cancelButtonColor: '#333',
            confirmButtonText: 'Sí, eliminar',
            cancelButtonText: 'Cancelar',
            background: '#1a1a1a',
            color: '#fff'
        }).then((result) => {
            if (result.isConfirmed) {
                if (btnEl && typeof btnEl === 'object') {
                    btnEl.disabled = true;
                }
                const params = new URLSearchParams();
                params.set('csrf', CSRF_TOKEN);
                params.set('action', action);
                params.set('id', String(id));
                fetch('admin_db.php', {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
                    },
                    credentials: 'include',
                    body: params
                })
                .then(async (r) => {
                    const ct = r.headers.get('Content-Type') || '';
                    if (ct.indexOf('application/json') !== -1) {
                        try { return await r.json(); } catch(e) {}
                    }
                    const txt = await r.text();
                    try { return JSON.parse(txt); } catch (e) { return { success: r.ok === true, error: 'Respuesta no JSON' }; }
                })
                .then(res => {
                    if (res && res.success) {
                        if (btnEl && typeof btnEl.closest === 'function') {
                            if (action === 'delete_template') {
                                const card = btnEl.closest('.template-card');
                                if (card) card.remove();
                            } else {
                                const row = btnEl.closest('tr');
                                if (row) row.remove();
                            }
                            if (btnEl) btnEl.disabled = false;
                        }
                        Swal.fire({
                            toast: true,
                            position: 'top-end',
                            icon: 'success',
                            title: 'Eliminado correctamente',
                            showConfirmButton: false,
                            timer: 1600,
                            background: '#1a1a1a',
                            color: '#fff'
                        });
                    } else {
                        if (btnEl) btnEl.disabled = false;
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: (res && (res.message || res.error)) ? (res.message || res.error) : 'Error al eliminar',
                            background: '#1a1a1a',
                            color: '#fff'
                        });
                    }
                })
                .catch(() => {
                    if (btnEl) btnEl.disabled = false;
                    Swal.fire({
                        icon: 'error',
                        title: 'Error de conexión',
                        text: 'No se pudo completar la acción.',
                        background: '#1a1a1a',
                        color: '#fff'
                    });
                });
            }
        });
    }

    // Modal Helpers
    async function openEditUser(user) {
        // Prepare HTML for Access Key management
        const akStatus = String(user.access_key_status || 'pending').toLowerCase();
        let accessKeyActions = '';
        if (String(user.rol || '').toLowerCase() === 'admin') {
            accessKeyActions = '<span style="color:#666; font-size:12px;">No aplica para Admin</span>';
        } else {
            if (akStatus === 'active') {
                accessKeyActions = `
                    <button type="button" class="swal2-confirm swal2-styled" style="background-color: #ef4444; margin: 0 5px;" onclick="Swal.close(); confirmRevokeAccessKey(${JSON.stringify(user).replace(/"/g, '&quot;')})">⛔ Revocar Llave</button>
                    <button type="button" class="swal2-confirm swal2-styled" style="background-color: #f59e0b; margin: 0 5px;" onclick="Swal.close(); openAccessKeyGenerate(${JSON.stringify(user).replace(/"/g, '&quot;')})">🔄 Regenerar</button>
                `;
            } else {
                accessKeyActions = `
                    <button type="button" class="swal2-confirm swal2-styled" style="background-color: #10b981; margin: 0 5px;" onclick="Swal.close(); openAccessKeyGenerate(${JSON.stringify(user).replace(/"/g, '&quot;')})">🔑 Generar Llave</button>
                `;
            }
        }

        const { value: formValues } = await Swal.fire({
            title: 'Editar Usuario',
            background: '#1a1a1a',
            color: '#fff',
            customClass: { popup: 'edit-user-modal' },
            buttonsStyling: false,
            confirmButtonText: 'Guardar Cambios',
            confirmButtonClass: 'swal2-confirm swal2-styled',
            cancelButtonText: 'Cancelar',
            cancelButtonClass: 'swal2-cancel swal2-styled',
            html: `
                <div class="edit-user-grid">
                    <div>
                        <div class="edit-user-label">Nombre</div>
                        <input id="swal-input1" class="swal2-input" placeholder="Nombre" value="${user.nombre}" ${String(user.email||'').toLowerCase()==='johanfan.ric@gmail.com' ? 'disabled' : ''}>
                    </div>
                    <div>
                        <div class="edit-user-label">Email</div>
                        <input id="swal-input2" class="swal2-input" placeholder="Email" value="${user.email}" ${String(user.email||'').toLowerCase()==='johanfan.ric@gmail.com' ? 'disabled' : ''}>
                    </div>
                    <div style="display:flex; gap:12px;">
                        <div style="flex:1;">
                            <div class="edit-user-label">Rol</div>
                            <select id="swal-input3" class="swal2-input" ${String(user.email||'').toLowerCase()==='johanfan.ric@gmail.com' ? 'disabled' : ''}>
                                <option value="user" ${user.rol === 'user' ? 'selected' : ''}>Usuario</option>
                                <option value="coach" ${user.rol === 'coach' ? 'selected' : ''}>Coach</option>
                                <option value="admin" ${user.rol === 'admin' ? 'selected' : ''}>Admin</option>
                            </select>
                        </div>
                        <div style="flex:1;">
                            <div class="edit-user-label">Estado de Cuenta</div>
                            <select id="swal-input4" class="swal2-input" ${String(user.email||'').toLowerCase()==='johanfan.ric@gmail.com' ? 'disabled' : ''}>
                                <option value="activo" ${(user.account_status || user.estado) === 'activo' ? 'selected' : ''}>Activo</option>
                                <option value="inactivo" ${(user.account_status || user.estado) === 'inactivo' ? 'selected' : ''}>Inactivo</option>
                                <option value="banned" ${(user.account_status || user.estado) === 'banned' ? 'selected' : ''}>Baneado</option>
                            </select>
                        </div>
                    </div>
                    ${String(user.email||'').toLowerCase()==='johanfan.ric@gmail.com' ? '<div style="font-size:12px;color:#aaa;">Cuenta protegida: nombre, email, rol y estado no pueden modificarse.</div>' : ''}
                    
                    <div style="margin-top: 15px; border-top: 1px solid #333; padding-top: 15px;">
                        <div class="edit-user-label">Gestión de Acceso (Llave)</div>
                        <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:10px;">
                            <input class="swal2-input" style="margin:0; width:60%; font-family:monospace;" placeholder="Sin llave" value="${user.access_key_code ? user.access_key_code : ''}" disabled>
                            <span style="font-size:12px; color:${akStatus==='active'?'#10b981':(akStatus==='revoked'?'#ef4444':'#888')}">${akStatus.toUpperCase()}</span>
                        </div>
                        <div style="text-align:center;">
                            ${accessKeyActions}
                        </div>
                    </div>
                </div>
            `,
            focusConfirm: false,
            showCancelButton: true,
            preConfirm: () => {
                return [
                    (function(){ var el=document.getElementById('swal-input1'); return el && el.disabled ? (user.nombre||'') : el.value; })(),
                    (function(){ var el=document.getElementById('swal-input2'); return el && el.disabled ? (user.email||'') : el.value; })(),
                    (function(){ var el=document.getElementById('swal-input3'); return el && el.disabled ? 'admin' : el.value; })(),
                    (function(){ var el=document.getElementById('swal-input4'); return el && el.disabled ? 'activo' : el.value; })()
                ]
            }
        });

        if (formValues) {
            submitForm('update_user', user.id_usuario, {
                nombre: formValues[0],
                email: formValues[1],
                rol: formValues[2],
                account_status: formValues[3] // Send as account_status to match DB column or logic
            });
        }
    }

    async function openAccessKeyGenerate(user) {
        const akStatus = String(user.access_key_status || 'pending');
        const akCode = String(user.access_key_code || '');
        if (String(user.rol || '').toLowerCase() === 'admin') {
            await Swal.fire({ title: 'No disponible', text: 'Las cuentas admin no gestionan Access desde aquí.', icon: 'info', background: '#1a1a1a', color: '#fff' });
            return;
        }
        if (akStatus === 'active') {
            await Swal.fire({
                title: 'Access activo',
                text: 'Este usuario ya tiene Access activo. Solo puedes revocarlo.',
                icon: 'info',
                background: '#1a1a1a',
                color: '#fff'
            });
            return;
        }
        const { value: code } = await Swal.fire({
            title: 'Generar/Activar Access Key',
            background: '#1a1a1a',
            color: '#fff',
            html: `
                <div style="text-align:left; font-size:12px; color:#ccc; margin-bottom:8px;">
                    Usuario: <strong>${user.nombre}</strong> (${user.email}) · ID: ${user.id_usuario}<br>
                    Estado actual: <span style="color:${akStatus==='active'?'#10b981':(akStatus==='revoked'?'#ef4444':'#f59e0b')}">${akStatus}</span><br>
                    Código actual: <span class="mono" style="color:#888;">${akCode ? akCode : '—'}</span>
                </div>
                <label style="display:block; font-size:12px; color:#ccc; text-align:left; margin-bottom:4px;">Nuevo código (opcional)</label>
                <input id="swal-ak-code" class="swal2-input" placeholder="Deja vacío para autogenerar">
            `,
            showCancelButton: true,
            confirmButtonText: 'Activar',
            cancelButtonText: 'Cancelar',
            focusConfirm: false,
            preConfirm: () => {
                return document.getElementById('swal-ak-code').value;
            }
        });
        if (code !== undefined) {
            submitForm('access_key_generate', user.id_usuario, { code: code });
        }
    }

    function confirmRevokeAccessKey(user) {
        if (String(user.rol || '').toLowerCase() === 'admin' || String(user.email || '').toLowerCase() === 'johanfan.ric@gmail.com') {
            Swal.fire({ title: 'Operación bloqueada', text: 'No se puede revocar Access a cuentas admin.', icon: 'warning', background: '#1a1a1a', color: '#fff' });
            return;
        }
        const akStatus = String(user.access_key_status || 'pending');
        if (akStatus === 'revoked') {
            Swal.fire({
                title: 'Ya revocado',
                text: 'Este usuario ya tiene Access revocado.',
                icon: 'info',
                background: '#1a1a1a',
                color: '#fff'
            });
            return;
        }
        Swal.fire({
            title: 'Revocar Access Key',
            text: 'El usuario perderá acceso inmediatamente.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#ef4444',
            cancelButtonColor: '#333',
            confirmButtonText: 'Revocar',
            cancelButtonText: 'Cancelar',
            background: '#1a1a1a',
            color: '#fff'
        }).then((result) => {
            if (result.isConfirmed) {
                submitForm('access_key_revoke', user.id_usuario, {});
            }
        });
    }

    async function openEditSub(sub) {
        const { value: formValues } = await Swal.fire({
            title: 'Editar Suscripción',
            background: '#1a1a1a',
            color: '#fff',
            html: `
                <p style="color:#aaa; font-size:12px; margin-bottom:10px; text-align:left;">
                    Usa este formulario solo para corregir desajustes o errores de datos. Los cambios se aplican sobre la suscripción local del usuario y no modifican directamente la suscripción en Stripe.
                </p>
                <label style="display:block; font-size:12px; color:#ccc; text-align:left; margin-bottom:4px;">ID interno del plan</label>
                <input id="swal-input1" class="swal2-input" placeholder="Ej: 1, 2, 3..." value="${sub.id_plan}">
                <label style="display:block; font-size:12px; color:#ccc; text-align:left; margin-bottom:4px;">Estado de la suscripción</label>
                <select id="swal-input2" class="swal2-input">
                    <option value="activa" ${sub.estado === 'activa' ? 'selected' : ''}>Activa</option>
                    <option value="cancelada" ${sub.estado === 'cancelada' ? 'selected' : ''}>Cancelada</option>
                    <option value="vencida" ${sub.estado === 'vencida' ? 'selected' : ''}>Vencida</option>
                </select>
                <label style="display:block; font-size:12px; color:#ccc; text-align:left; margin-bottom:4px;">Fecha de fin (base de datos)</label>
                <input id="swal-input3" class="swal2-input" type="date" value="${sub.fecha_fin ? sub.fecha_fin.split(' ')[0] : ''}">
            `,
            focusConfirm: false,
            showCancelButton: true,
            preConfirm: () => {
                return [
                    document.getElementById('swal-input1').value,
                    document.getElementById('swal-input2').value,
                    document.getElementById('swal-input3').value
                ]
            }
        });

        if (formValues) {
            submitForm('update_sub', sub.id_suscripcion, {
                id_plan: formValues[0],
                estado: formValues[1],
                fecha_fin: formValues[2]
            });
        }
    }

    async function openEditPayment(payment) {
        const { value: formValues } = await Swal.fire({
            title: 'Editar Pago',
            background: '#1a1a1a',
            color: '#fff',
            html: `
                <p style="color:#aaa; font-size:12px; margin-bottom:10px; text-align:left;">
                    Ajusta solo el registro interno del pago. Esto no lanza cargos nuevos ni revierte cobros existentes en la pasarela.
                </p>
                <label style="display:block; font-size:12px; color:#ccc; text-align:left; margin-bottom:4px;">Monto registrado</label>
                <input id="swal-input1" class="swal2-input" type="number" step="0.01" value="${payment.monto}">
                <label style="display:block; font-size:12px; color:#ccc; text-align:left; margin-bottom:4px;">Estado del pago</label>
                <select id="swal-input2" class="swal2-input">
                    <option value="exitoso" ${payment.estado === 'exitoso' ? 'selected' : ''}>Exitoso</option>
                    <option value="pendiente" ${payment.estado === 'pendiente' ? 'selected' : ''}>Pendiente</option>
                    <option value="fallido" ${payment.estado === 'fallido' ? 'selected' : ''}>Fallido</option>
                </select>
            `,
            focusConfirm: false,
            showCancelButton: true,
            preConfirm: () => {
                return [
                    document.getElementById('swal-input1').value,
                    document.getElementById('swal-input2').value
                ]
            }
        });

        if (formValues) {
            submitForm('update_payment', payment.id_pago, {
                monto: formValues[0],
                estado: formValues[1]
            });
        }
    }

    async function openViewComment(comment) {
        var txt = String(comment.contenido || '');
        function esc(s){ return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
        var html = '<div style="text-align:left;"><div style="border:1px solid #444;border-radius:4px;padding:12px;background:#111;color:#eee;white-space:pre-wrap;word-break:break-word;font-family:JetBrains Mono,monospace;font-size:14px;line-height:1.5;max-width:72vw;">' + esc(txt) + '</div></div>';
        await Swal.fire({
            title: 'Contenido',
            html: html,
            width: '56em',
            confirmButtonText: 'Cerrar',
            background: '#1a1a1a',
            color: '#fff',
            showCancelButton: false
        });
    }

    async function openCreatePlan() {
        const { value: formValues } = await Swal.fire({
            title: 'Nuevo Plan',
            background: '#1a1a1a',
            color: '#fff',
            html: `
                <input id="swal-input1" class="swal2-input" placeholder="Nombre">
                <input id="swal-input2" class="swal2-input" type="number" step="0.01" placeholder="Precio">
                <input id="swal-input3" class="swal2-input" type="number" placeholder="Días de Duración">
                <input id="swal-input4" class="swal2-input" placeholder="Stripe Price ID">
                <select id="swal-input5" class="swal2-input">
                    <option value="1">Activo</option>
                    <option value="0">Inactivo</option>
                </select>
            `,
            focusConfirm: false,
            showCancelButton: true,
            preConfirm: () => {
                return [
                    document.getElementById('swal-input1').value,
                    document.getElementById('swal-input2').value,
                    document.getElementById('swal-input3').value,
                    document.getElementById('swal-input4').value,
                    document.getElementById('swal-input5').value
                ]
            }
        });

        if (formValues) {
            submitForm('create_plan', 0, {
                nombre: formValues[0],
                precio: formValues[1],
                duracion_dias: formValues[2],
                stripe_price_id: formValues[3],
                activo: formValues[4]
            });
        }
    }

    async function openEditPlan(plan) {
        const { value: formValues } = await Swal.fire({
            title: 'Editar Plan',
            background: '#1a1a1a',
            color: '#fff',
            html: `
                <input id="swal-input1" class="swal2-input" placeholder="Nombre" value="${plan.nombre}">
                <input id="swal-input2" class="swal2-input" type="number" step="0.01" placeholder="Precio" value="${plan.precio}">
                <input id="swal-input3" class="swal2-input" type="number" placeholder="Días" value="${plan.duracion_dias}">
                <input id="swal-input4" class="swal2-input" placeholder="Stripe ID" value="${plan.stripe_price_id || ''}">
                <select id="swal-input5" class="swal2-input">
                    <option value="1" ${plan.activo == 1 ? 'selected' : ''}>Activo</option>
                    <option value="0" ${plan.activo == 0 ? 'selected' : ''}>Inactivo</option>
                </select>
            `,
            focusConfirm: false,
            showCancelButton: true,
            preConfirm: () => {
                return [
                    document.getElementById('swal-input1').value,
                    document.getElementById('swal-input2').value,
                    document.getElementById('swal-input3').value,
                    document.getElementById('swal-input4').value,
                    document.getElementById('swal-input5').value
                ]
            }
        });

        if (formValues) {
            submitForm('update_plan', plan.id_plan, {
                nombre: formValues[0],
                precio: formValues[1],
                duracion_dias: formValues[2],
                stripe_price_id: formValues[3],
                activo: formValues[4]
            });
        }
    }

    async function openCreateTemplate() {
        const { value: formValues } = await Swal.fire({
            title: 'Nueva Plantilla',
            background: '#1a1a1a',
            color: '#fff',
            width: 900,
            customClass: {
                popup: 'template-builder-modal'
            },
            html: `
                <div style="text-align:left; font-size:13px; color:#ddd; margin-bottom:8px;">
                    Define el nombre, la descripción y los ejercicios de esta plantilla. Puedes organizarla por días para reflejar tu estructura de entrenamiento.
                </div>
                <div style="display:flex; gap:12px; margin-bottom:8px;">
                    <input id="swal-input1" class="swal2-input" placeholder="Nombre" style="flex:1;">
                    <input id="swal-input2" class="swal2-input" placeholder="Descripción" style="flex:1;">
                </div>
                <div id="template-builder-container" style="max-height:320px; overflow-y:auto; margin-top:10px;"></div>
                <div style="margin-top:10px; text-align:right;">
                    <button type="button" id="add-day-btn" class="btn-primary-sm">+ Añadir día</button>
                </div>
            `,
            focusConfirm: false,
            showCancelButton: true,
            customClass: { confirmButton: 'modal-btn-confirm', cancelButton: 'modal-btn-cancel' },
            confirmButtonColor: '#7c6cf4',
            cancelButtonColor: '#6b7280',
            didOpen: async () => {
                if (typeof loadTechniquesLibrary === 'function') {
                    await loadTechniquesLibrary();
                }
                await initTemplateBuilder(null);
            },
            preConfirm: () => {
                const nombre = document.getElementById('swal-input1').value;
                const descripcion = document.getElementById('swal-input2').value;
                const contenido = buildTemplateJsonFromBuilder();
                if (!nombre) {
                    Swal.showValidationMessage('El nombre es obligatorio.');
                    return false;
                }
                if (!contenido) {
                    Swal.showValidationMessage('Agrega al menos un ejercicio.');
                    return false;
                }
                return [nombre, descripcion, contenido];
            }
        });

        if (formValues) {
            submitForm('create_template', 0, {
                nombre: formValues[0],
                descripcion: formValues[1],
                contenido: formValues[2]
            });
        }
    }

    async function openAssignTemplate(tpl) {
        let selectedUserId = null;
        let selectedUserLabel = '';

        const result = await Swal.fire({
            title: 'Asignar Rutina a Usuario',
            background: '#1a1a1a',
            color: '#fff',
            html: `
                <div style="text-align:left; font-size:13px; color:#ddd; margin-bottom:8px;">
                    Elige al atleta al que quieres asignar esta plantilla. Puedes buscar por nombre o email, o desplazarte por la lista completa.
                </div>
                <div style="text-align:left;">
                    <label style="font-size:12px; text-transform:uppercase; color:#aaa; display:block; margin-bottom:6px;">Buscar usuario</label>
                    <input id="swal-user-search" class="swal2-input" placeholder="Ej: Juan Pérez o juan@email.com" autocomplete="off">
                    <div id="swal-user-results" style="max-height:260px; overflow-y:auto; margin-top:8px; border:1px solid #333; background:#111; border-radius:4px;"></div>
                    <div id="swal-user-selected" style="margin-top:8px; font-size:12px; color:#fdb931; display:none;"></div>
                </div>
            `,
            focusConfirm: false,
            showCancelButton: true,
            confirmButtonText: 'Seleccionar usuario',
            didOpen: () => {
                const input = document.getElementById('swal-user-search');
                const resultsBox = document.getElementById('swal-user-results');
                const selectedBox = document.getElementById('swal-user-selected');
                const confirmBtn = Swal.getConfirmButton();
                let searchTimeout;

                confirmBtn.disabled = true;

                function renderList(users, emptyMessage) {
                    resultsBox.innerHTML = '';
                    if (!users || users.length === 0) {
                        const empty = document.createElement('div');
                        empty.textContent = emptyMessage;
                        empty.style.padding = '8px 10px';
                        empty.style.fontSize = '12px';
                        empty.style.color = '#888';
                        resultsBox.appendChild(empty);
                        return;
                    }

                    users.forEach(function(u) {
                        const row = document.createElement('div');
                        row.style.display = 'flex';
                        row.style.alignItems = 'center';
                        row.style.justifyContent = 'space-between';
                        row.style.padding = '8px 10px';
                        row.style.borderBottom = '1px solid #333';
                        row.style.fontSize = '13px';
                        row.style.color = '#eee';

                        const info = document.createElement('div');
                        info.innerHTML = '<div style="font-weight:500;">' + u.nombre + '</div><div style="font-size:11px; color:#aaa;">' + u.email + ' · ID: ' + u.id_usuario + '</div>';

                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.textContent = 'Seleccionar';
                        btn.style.fontSize = '11px';
                        btn.style.padding = '4px 10px';
                        btn.style.border = 'none';
                        btn.style.borderRadius = '3px';
                        btn.style.backgroundColor = '#fdb931';
                        btn.style.color = '#000';
                        btn.style.cursor = 'pointer';

                        btn.onclick = () => {
                            selectedUserId = u.id_usuario;
                            selectedUserLabel = u.nombre + ' (' + u.email + ')';
                            selectedBox.textContent = 'Usuario seleccionado: ' + selectedUserLabel + ' · ID: ' + u.id_usuario;
                            selectedBox.style.display = 'block';

                            Array.prototype.forEach.call(resultsBox.children, function(child) {
                                child.style.backgroundColor = 'transparent';
                            });
                            row.style.backgroundColor = '#222';

                            confirmBtn.disabled = false;
                            confirmBtn.textContent = 'Asignar a ' + u.nombre;
                        };

                        row.appendChild(info);
                        row.appendChild(btn);
                        resultsBox.appendChild(row);
                    });
                }

                function loadAllUsers() {
                    resultsBox.innerHTML = '';
                    const loading = document.createElement('div');
                    loading.textContent = 'Cargando lista de usuarios...';
                    loading.style.padding = '8px 10px';
                    loading.style.fontSize = '12px';
                    loading.style.color = '#888';
                    resultsBox.appendChild(loading);

                    fetch('api_rutinas.php?action=search_users&all=1')
                        .then(r => r.json())
                        .then(res => {
                            renderList(res.data || [], 'No hay usuarios disponibles.');
                        })
                        .catch(err => {
                            console.error(err);
                            renderList([], 'No se pudo cargar la lista de usuarios. Revisa la conexión o la base de datos.');
                        });
                }

                loadAllUsers();

                input.addEventListener('input', function() {
                    clearTimeout(searchTimeout);
                    const q = this.value.trim();

                    if (q.length < 2) {
                        loadAllUsers();
                        return;
                    }

                    resultsBox.innerHTML = '';
                    const loading = document.createElement('div');
                    loading.textContent = 'Buscando usuarios...';
                    loading.style.padding = '8px 10px';
                    loading.style.fontSize = '12px';
                    loading.style.color = '#888';
                    resultsBox.appendChild(loading);

                    searchTimeout = setTimeout(() => {
                        fetch('api_rutinas.php?action=search_users&q=' + encodeURIComponent(q))
                            .then(r => r.json())
                            .then(res => {
                                renderList(res.data || [], 'No se encontraron usuarios con ese criterio.');
                            })
                            .catch(err => {
                                console.error(err);
                                renderList([], 'Error al buscar usuarios. Revisa la conexión o la base de datos.');
                            });
                    }, 300);
                });
            },
            preConfirm: () => {
                if (!selectedUserId) {
                    Swal.showValidationMessage('Debes seleccionar un usuario.');
                    return false;
                }
                return true;
            }
        });

        if (result.isConfirmed && selectedUserId) {
            const proceed = () => {
                submitForm('assign_template', 0, {
                    id_plantilla: tpl.id_plantilla,
                    id_usuario: selectedUserId
                });
            };

            fetch('api_rutinas.php?user_id=' + encodeURIComponent(selectedUserId))
                .then(r => r.json())
                .then(res => {
                    const routines = Array.isArray(res.data) ? res.data : [];
                    if (!routines.length) {
                        proceed();
                        return;
                    }

                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            title: 'Usuario ya tiene rutinas',
                            text: 'Este usuario ya tiene una o más rutinas asignadas. ¿Seguro que quieres agregar otra rutina desde esta plantilla?',
                            icon: 'warning',
                            showCancelButton: true,
                            confirmButtonText: 'Sí, asignar',
                            cancelButtonText: 'Cancelar',
                            background: '#111',
                            color: '#fff',
                            confirmButtonColor: '#fbbf24',
                            cancelButtonColor: 'transparent',
                            reverseButtons: true
                        }).then(confirmResult => {
                            if (confirmResult.isConfirmed) {
                                proceed();
                            }
                        });
                    } else {
                        if (confirm('Este usuario ya tiene al menos una rutina. ¿Seguro que quieres agregar otra rutina desde esta plantilla?')) {
                            proceed();
                        }
                    }
                })
                .catch(err => {
                    console.error(err);
                    proceed();
                });
        }
    }

    async function openEditTemplate(tpl) {
        const { value: formValues } = await Swal.fire({
            title: 'Editar Plantilla',
            background: '#1a1a1a',
            color: '#fff',
            width: 900,
            customClass: {
                popup: 'template-builder-modal'
            },
            html: `
                <div style="text-align:left; font-size:13px; color:#ddd; margin-bottom:8px;">
                    Ajusta el contenido de la plantilla y revisa los ejercicios de cada día con mayor espacio en pantalla.
                </div>
                <div style="display:flex; gap:12px; margin-bottom:8px;">
                    <input id="swal-input1" class="swal2-input" placeholder="Nombre" value="${tpl.nombre}" style="flex:1;">
                    <input id="swal-input2" class="swal2-input" placeholder="Descripción" value="${tpl.descripcion}" style="flex:1;">
                </div>
                <div id="template-builder-container" style="max-height:320px; overflow-y:auto; margin-top:10px;"></div>
                <div style="margin-top:10px; text-align:right;">
                    <button type="button" id="add-day-btn" class="btn-primary-sm">+ Añadir día</button>
                </div>
            `,
            focusConfirm: false,
            showCancelButton: true,
            customClass: { confirmButton: 'modal-btn-confirm', cancelButton: 'modal-btn-cancel' },
            confirmButtonColor: '#7c6cf4',
            cancelButtonColor: '#6b7280',
            didOpen: async () => {
                let existing = null;
                try {
                    if (tpl.contenido) {
                        existing = JSON.parse(tpl.contenido);
                    }
                } catch (e) {
                    existing = null;
                }
                if (typeof loadTechniquesLibrary === 'function') {
                    await loadTechniquesLibrary();
                }
                await initTemplateBuilder(existing);
            },
            preConfirm: () => {
                const nombre = document.getElementById('swal-input1').value;
                const descripcion = document.getElementById('swal-input2').value;
                const contenido = buildTemplateJsonFromBuilder();
                if (!nombre) {
                    Swal.showValidationMessage('El nombre es obligatorio.');
                    return false;
                }
                if (!contenido) {
                    Swal.showValidationMessage('Agrega al menos un ejercicio.');
                    return false;
                }
                return [nombre, descripcion, contenido];
            }
        });

        if (formValues) {
            submitForm('update_template', tpl.id_plantilla, {
                nombre: formValues[0],
                descripcion: formValues[1],
                contenido: formValues[2]
            });
        }
    }

    function submitForm(action, id, data) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `<input type="hidden" name="csrf" value="${CSRF_TOKEN}"><input type="hidden" name="action" value="${action}"><input type="hidden" name="id" value="${id}">`;

        for (const [key, value] of Object.entries(data)) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = key;
            input.value = value;
            form.appendChild(input);
        }

        const activeView = document.querySelector('.view-container.active');
        let redirectView = '';
        let redirectTab = '';
        if (activeView && activeView.id && activeView.id.endsWith('-view')) {
            redirectView = activeView.id.replace('-view', '');
        }
        if (redirectView === 'settings') {
            const activeSection = document.querySelector('#settings-view .section.active');
            if (activeSection && activeSection.id) {
                redirectTab = activeSection.id;
            }
        }
        if (redirectView) {
            const inputView = document.createElement('input');
            inputView.type = 'hidden';
            inputView.name = 'redirect_view';
            inputView.value = redirectView;
            form.appendChild(inputView);
        }
        if (redirectTab) {
            const inputTab = document.createElement('input');
            inputTab.type = 'hidden';
            inputTab.name = 'redirect_tab';
            inputTab.value = redirectTab;
            form.appendChild(inputTab);
        }

        document.body.appendChild(form);
        form.submit();
    }

    async function initTemplateBuilder(existing) {
        const container = document.getElementById('template-builder-container');
        container.innerHTML = '';
        const addDayBtn = document.getElementById('add-day-btn');
        addDayBtn.onclick = function() {
            addDayBlock(container, null);
            refreshBuilderTechSelects();
        };
        if (!Array.isArray(window.TECH_LIBRARY) || window.TECH_LIBRARY.length === 0) {
            try { await loadTechniquesLibrary(); } catch (e) {}
        }
        if (existing) {
            if (Array.isArray(existing.dias) && existing.dias.length > 0) {
                existing.dias.forEach(function(day, index) {
                    addDayBlock(container, day, index + 1);
                });
                refreshBuilderTechSelects();
                return;
            }
            if (Array.isArray(existing) && existing.length > 0) {
                addDayBlock(container, { nombre: 'Día 1', ejercicios: existing }, 1);
                refreshBuilderTechSelects();
                return;
            }
        }
        addDayBlock(container, null);
        refreshBuilderTechSelects();
    }

    function addDayBlock(container, dayData, forcedIndex) {
        const index = forcedIndex || container.querySelectorAll('.builder-day').length + 1;
        const day = document.createElement('div');
        day.className = 'builder-day';
        day.style.marginBottom = '15px';
        day.innerHTML = `
            <div class="builder-day-header">
                <input class="builder-day-title" value="${dayData && dayData.nombre ? dayData.nombre : 'Día ' + index}">
                <div class="action-buttons">
                    <button type="button" class="btn-icon toggle-day">▾</button>
                    <button type="button" class="btn-icon duplicate-day">⧉</button>
                    <button type="button" class="btn-icon delete-day">🗑️</button>
                </div>
            </div>
            <table class="builder-table">
                <thead>
                    <tr>
                        <th>Músculo</th>
                        <th>Ejercicio</th>
                        <th>Técnica</th>
                        <th>Series</th>
                        <th>Reps</th>
                        <th>Peso</th>
                        <th>RPE plan</th>
                        <th>Descanso</th>
                        <th>Notas</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
            <div style="margin-top:8px; text-align:right;">
                <button type="button" class="btn-primary-sm add-exercise-btn">+ Añadir ejercicio</button>
            </div>
        `;
        container.appendChild(day);
        const tbody = day.querySelector('tbody');
        const addExerciseBtn = day.querySelector('.add-exercise-btn');
        addExerciseBtn.onclick = function() {
            addExerciseRow(tbody, null);
        };
        const deleteDayBtn = day.querySelector('.delete-day');
        deleteDayBtn.onclick = function() {
            day.remove();
        };
        const toggleBtn = day.querySelector('.toggle-day');
        if (toggleBtn) {
            toggleBtn.onclick = function() {
                day.classList.toggle('collapsed');
                toggleBtn.textContent = day.classList.contains('collapsed') ? '▸' : '▾';
            };
        }
        const dupDayBtn = day.querySelector('.duplicate-day');
        if (dupDayBtn) {
            dupDayBtn.onclick = function() {
                duplicateDay(day);
            };
        }
        if (dayData && Array.isArray(dayData.ejercicios) && dayData.ejercicios.length > 0) {
            dayData.ejercicios.forEach(function(ex) {
                addExerciseRow(tbody, ex);
            });
        } else {
            addExerciseRow(tbody, null);
        }
        attachTbodyDnd(tbody);
    }

    function addExerciseRow(tbody, exData) {
        const tr = document.createElement('tr');
        tr.className = 'builder-exercise-row';
        let selectedTech = exData && exData.tech_slug ? String(exData.tech_slug).trim() : '';
        if (!selectedTech && exData && exData.ejercicio) {
            const guess = techMakeSlug(String(exData.ejercicio));
            const exists = getTechBySlug(guess);
            if (exists && exists.slug) selectedTech = exists.slug;
        }
        const techOptions = '<div class="tech-select-wrap"><select class="builder-input" data-field="tech_slug">' + buildTechOptions(selectedTech) + '</select><div class="tech-thumb"><img loading="lazy" alt="Vista previa técnica"></div><button type="button" class="btn-preview" disabled>Ver</button></div>';
        tr.innerHTML = `
            <td><input class="builder-input" data-field="musculo" placeholder="Músculo" value="${exData && exData.musculo ? exData.musculo : ''}"></td>
            <td><input class="builder-input" data-field="ejercicio" placeholder="Ejercicio" value="${exData ? (exData.ejercicio || exData.nombre || '') : ''}"></td>
            <td>${techOptions}</td>
            <td><input class="builder-input" data-field="series" placeholder="Series" value="${exData && exData.series ? exData.series : ''}"></td>
            <td><input class="builder-input" data-field="reps" placeholder="Reps" value="${exData ? (exData.reps || exData.repeticiones || '') : ''}"></td>
            <td><input class="builder-input" data-field="peso" placeholder="Peso" value="${exData && exData.peso ? exData.peso : ''}"></td>
            <td><input class="builder-input" data-field="rpe" placeholder="RPE plan" value="${exData && (exData.rpe || exData.rpe_plan) ? (exData.rpe || exData.rpe_plan) : ''}"></td>
            <td><input class="builder-input" data-field="descanso" placeholder="Descanso" value="${exData && exData.descanso ? exData.descanso : ''}"></td>
            <td><input class="builder-input" data-field="notas" placeholder="Notas" value="${exData && exData.notas ? exData.notas : ''}"></td>
            <td class="actions-cell">
                <div class="action-buttons">
                    <button type="button" class="btn-icon duplicate-exercise">⧉</button>
                    <button type="button" class="btn-icon delete-exercise">🗑️</button>
                </div>
            </td>
        `;
        tbody.appendChild(tr);
        tr.classList.add('flash');
        setTimeout(function(){ tr.classList.remove('flash'); }, 800);
        attachRowDrag(tr);
        const techSel = tr.querySelector('select[data-field="tech_slug"]');
        if (techSel) {
            techSel.addEventListener('change', function(){ updateRowTechThumb(tr); });
            updateRowTechThumb(tr);
        }
        const previewBtn = tr.querySelector('.btn-preview');
        if (previewBtn) {
            previewBtn.onclick = function() {
                const sel = tr.querySelector('select[data-field="tech_slug"]');
                const tech = sel ? getTechBySlug(sel.value) : null;
                if (!tech || !tech.youtube_id) return;
                openTechPreview(tech.youtube_id, tech.nombre || tech.slug || '');
            };
        }
        const dupBtn = tr.querySelector('.duplicate-exercise');
        if (dupBtn) {
            dupBtn.onclick = function() {
                duplicateExerciseRow(tr);
            };
        }
        const deleteBtn = tr.querySelector('.delete-exercise');
        deleteBtn.onclick = function() {
            tr.remove();
        };
    }

    function buildTemplateJsonFromBuilder() {
        const container = document.getElementById('template-builder-container');
        const dayNodes = container.querySelectorAll('.builder-day');
        const dias = [];
        dayNodes.forEach(function(dayNode, index) {
            const nameInput = dayNode.querySelector('.builder-day-title');
            const dayName = nameInput && nameInput.value ? nameInput.value : 'Día ' + (index + 1);
            const rows = dayNode.querySelectorAll('.builder-exercise-row');
            const ejercicios = [];
            rows.forEach(function(row) {
                const musculo = row.querySelector('input[data-field="musculo"]').value.trim();
                const ejercicio = row.querySelector('input[data-field="ejercicio"]').value.trim();
                const techSlug = (row.querySelector('select[data-field="tech_slug"]') || { value: '' }).value.trim();
                const series = row.querySelector('input[data-field="series"]').value.trim();
                const reps = row.querySelector('input[data-field="reps"]').value.trim();
                const peso = row.querySelector('input[data-field="peso"]').value.trim();
                const rpe = row.querySelector('input[data-field="rpe"]').value.trim();
                const descanso = row.querySelector('input[data-field="descanso"]').value.trim();
                const notas = row.querySelector('input[data-field="notas"]').value.trim();
                if (ejercicio) {
                    ejercicios.push({ musculo: musculo, ejercicio: ejercicio, tech_slug: techSlug, series: series, reps: reps, peso: peso, rpe: rpe, descanso: descanso, notas: notas });
                }
            });
            if (ejercicios.length > 0) {
                dias.push({ nombre: dayName, dia: index + 1, ejercicios: ejercicios });
            }
        });
        if (dias.length === 0) {
            return '';
        }
        return JSON.stringify({ dias: dias });
    }

    function buildTechOptions(selectedSlug) {
        const list = Array.isArray(window.TECH_LIBRARY) ? window.TECH_LIBRARY : [];
        const sel = String(selectedSlug || '').trim();
        let html = '<option value="">Sin técnica</option>';
        for (let i = 0; i < list.length; i++) {
            const slug = String(list[i].slug || '').trim();
            if (!slug) continue;
            const name = String(list[i].nombre || slug).trim();
            const s = sel && sel === slug ? ' selected' : '';
            html += '<option value="' + slug + '"' + s + '>' + name + '</option>';
        }
        return html;
    }
    function getTechBySlug(slug) {
        const list = Array.isArray(window.TECH_LIBRARY) ? window.TECH_LIBRARY : [];
        const s = String(slug || '').trim();
        if (!s) return null;
        for (let i = 0; i < list.length; i++) {
            if (String(list[i].slug || '').trim() === s) return list[i];
        }
        return null;
    }
    function updateRowTechThumb(row) {
        const sel = row.querySelector('select[data-field="tech_slug"]');
        const wrap = row.querySelector('.tech-thumb');
        const img = wrap ? wrap.querySelector('img') : null;
        const preview = row.querySelector('.btn-preview');
        if (!sel || !wrap || !img) return;
        const tech = getTechBySlug(sel.value);
        if (tech && tech.youtube_id) {
            const id = techExtractYoutubeId(String(tech.youtube_id).trim());
            const src = id ? ('https://i.ytimg.com/vi/' + encodeURIComponent(id) + '/hqdefault.jpg') : '';
            img.onerror = function(){ wrap.style.display = 'none'; img.removeAttribute('src'); };
            img.onload = function(){ wrap.style.display = src ? 'inline-block' : 'none'; };
            if (src) {
                img.src = src;
                wrap.style.display = 'inline-block';
                if (preview) preview.disabled = false;
            } else {
                img.src = '';
                wrap.style.display = 'none';
                if (preview) preview.disabled = false;
            }
        } else {
            img.src = '';
            wrap.style.display = 'none';
            if (preview) preview.disabled = true;
        }
    }
    function openTechPreview(youtubeRaw, title) {
        if (!youtubeRaw) return;
        const raw = String(youtubeRaw).trim();
        const id = techExtractYoutubeId(raw);
        if (!id) {
            Swal.fire({ icon: 'info', title: 'Video no disponible', text: 'No se pudo extraer el ID de YouTube', background: '#1a1a1a', color: '#fff' });
            return;
        }
        const isShort = /youtube\.com\/shorts\//i.test(raw);
        const origin = (location && location.origin) ? encodeURIComponent(location.origin) : '';
        const base = isShort ? 'https://www.youtube.com/embed/shorts/' : 'https://www.youtube.com/embed/';
        const src = base + encodeURIComponent(id) + '?autoplay=1&rel=0&modestbranding=1&playsinline=1&enablejsapi=1' + (origin ? ('&origin=' + origin) : '');
        Swal.fire({
            title: title || 'Vista previa',
            html: '<div style="position:relative;padding-top:56.25%;border:1px solid #333;border-radius:6px;overflow:hidden;background:#000;">'
                + '<iframe src="' + src + '" frameborder="0" '
                + 'allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; fullscreen" '
                + 'referrerpolicy="strict-origin-when-cross-origin" allowfullscreen '
                + 'style="position:absolute;top:0;left:0;width:100%;height:100%;"></iframe></div>',
            background: '#1a1a1a',
            color: '#fff',
            width: 800,
            showConfirmButton: true,
            confirmButtonText: 'Cerrar'
        });
    }
    function refreshBuilderTechSelects() {
        const container = document.getElementById('template-builder-container');
        if (!container) return;
        const selects = container.querySelectorAll('select[data-field="tech_slug"]');
        selects.forEach(function(s){
            const current = String((s.value || '')).trim();
            s.innerHTML = buildTechOptions(current);
            s.value = current;
            const row = s.closest('tr');
            if (row) updateRowTechThumb(row);
        });
    }
    function duplicateExerciseRow(row) {
        const tbody = row.parentElement;
        if (!tbody) return;
        const exData = {
            musculo: row.querySelector('input[data-field="musculo"]').value,
            ejercicio: row.querySelector('input[data-field="ejercicio"]').value,
            tech_slug: (row.querySelector('select[data-field="tech_slug"]') || { value: '' }).value,
            series: row.querySelector('input[data-field="series"]').value,
            reps: row.querySelector('input[data-field="reps"]').value,
            peso: row.querySelector('input[data-field="peso"]').value,
            rpe: row.querySelector('input[data-field="rpe"]').value,
            descanso: row.querySelector('input[data-field="descanso"]').value,
            notas: row.querySelector('input[data-field="notas"]').value
        };
        addExerciseRow(tbody, exData);
        refreshBuilderTechSelects();
    }
    function duplicateDay(dayNode) {
        const container = document.getElementById('template-builder-container');
        if (!container) return;
        const rows = dayNode.querySelectorAll('.builder-exercise-row');
        const ejercicios = [];
        rows.forEach(function(row) {
            const exData = {
                musculo: row.querySelector('input[data-field="musculo"]').value,
                ejercicio: row.querySelector('input[data-field="ejercicio"]').value,
                tech_slug: (row.querySelector('select[data-field="tech_slug"]') || { value: '' }).value,
                series: row.querySelector('input[data-field="series"]').value,
                reps: row.querySelector('input[data-field="reps"]').value,
                peso: row.querySelector('input[data-field="peso"]').value,
                rpe: row.querySelector('input[data-field="rpe"]').value,
                descanso: row.querySelector('input[data-field="descanso"]').value,
                notas: row.querySelector('input[data-field="notas"]').value
            };
            ejercicios.push(exData);
        });
        const nameInput = dayNode.querySelector('.builder-day-title');
        const baseName = nameInput && nameInput.value ? nameInput.value : 'Día';
        addDayBlock(container, { nombre: baseName + ' copia', ejercicios: ejercicios }, null);
        refreshBuilderTechSelects();
    }
    let DND_DRAG_ROW = null;
    function attachRowDrag(tr) {
        tr.setAttribute('draggable', 'true');
        tr.addEventListener('dragstart', function() {
            DND_DRAG_ROW = tr;
            tr.classList.add('dragging');
        });
        tr.addEventListener('dragend', function() {
            tr.classList.remove('dragging');
            DND_DRAG_ROW = null;
        });
    }
    function attachTbodyDnd(tbody) {
        if (tbody._dnd) return;
        tbody._dnd = true;
        tbody.addEventListener('dragover', function(e) {
            e.preventDefault();
            if (!DND_DRAG_ROW) return;
            const targetRow = e.target.closest('tr.builder-exercise-row');
            if (!targetRow || targetRow === DND_DRAG_ROW) return;
            const rect = targetRow.getBoundingClientRect();
            const before = e.clientY < rect.top + rect.height / 2;
            if (before) {
                tbody.insertBefore(DND_DRAG_ROW, targetRow);
            } else {
                tbody.insertBefore(DND_DRAG_ROW, targetRow.nextSibling);
            }
        });
        tbody.addEventListener('drop', function(e) {
            e.preventDefault();
        });
    }
    function techMakeSlug(str) {
        return String(str || '')
            .toLowerCase()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-+|-+$/g, '');
    }
    function techExtractYoutubeId(url) {
        url = String(url || '').trim();
        var m = url.match(/youtube\.com\/shorts\/([A-Za-z0-9_-]{6,})/i);
        if (m && m[1]) return m[1];
        m = url.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/)([A-Za-z0-9_-]{6,})/i);
        if (m && m[1]) return m[1];
        if (/^[A-Za-z0-9_-]{6,}$/.test(url)) return url;
        return '';
    }
    function resetTechniqueForm() {
        var nombre = document.getElementById('techNombre');
        var slug = document.getElementById('techSlug');
        var ytUrl = document.getElementById('techYoutubeUrl');
        var ytId = document.getElementById('techYoutubeId');
        var desc = document.getElementById('techDescripcion');
        var pts = document.getElementById('techPuntosClave');
        var errs = document.getElementById('techErroresComunes');
        if (nombre) nombre.value = '';
        if (slug) slug.value = '';
        if (ytUrl) ytUrl.value = '';
        if (ytId) ytId.value = '';
        if (desc) desc.value = '';
        if (pts) pts.value = '';
        if (errs) errs.value = '';
        updateTechPreview();
    }
    function populateTechNamesDatalist(list) {
        var dl = document.getElementById('techNames');
        if (!dl) return;
        dl.innerHTML = '';
        var names = [];
        if (Array.isArray(list)) {
            list.forEach(function(ex){ if (ex && ex.nombre) names.push(ex.nombre); });
        }
        names = Array.from(new Set(names));
        names.forEach(function(n){
            var opt = document.createElement('option');
            opt.value = n;
            dl.appendChild(opt);
        });
    }
    function renderTechniques(list) {
        window.TECH_LIBRARY = Array.isArray(list) ? list : [];
        populateTechNamesDatalist(window.TECH_LIBRARY);
        var listEl = document.getElementById('techniquesList');
        var emptyEl = document.getElementById('techniquesEmpty');
        if (!listEl) return;
        listEl.innerHTML = '';
        if (!window.TECH_LIBRARY.length) {
            if (emptyEl) emptyEl.style.display = 'block';
            return;
        } else {
            if (emptyEl) emptyEl.style.display = 'none';
        }
        window.TECH_LIBRARY.forEach(function(ex){
            var card = document.createElement('div');
            card.className = 'client-card';
            var ytRaw = String(ex.youtube_id || '').trim();
            var id = techExtractYoutubeId(ytRaw);
            var thumb = id ? ('https://i.ytimg.com/vi/' + encodeURIComponent(id) + '/hqdefault.jpg') : '';
            card.innerHTML = ''
                + '<div class="client-header">'
                + '  <div class="client-info"><h3>' + (ex.nombre || '') + '</h3><p>' + (ex.slug || '') + '</p></div>'
                + '  <div class="client-avatar">🎓</div>'
                + '</div>'
                + (thumb ? ('<img src="' + thumb + '" alt="" style="width:100%; border:1px solid #222;">') : '')
                + '<div class="client-actions">'
                + '  <button class="btn-full">Editar</button>'
                + '  <button class="btn-outline">🗑️</button>'
                + '</div>';
            listEl.appendChild(card);
            var btns = card.querySelectorAll('.client-actions button');
            if (btns[0]) btns[0].onclick = function(){ editTechnique(ex); };
            if (btns[1]) btns[1].onclick = function(){ deleteTechnique(ex.slug, ex.nombre || ex.slug); };
        });
    }
    async function loadTechniquesLibrary() {
        try {
            const response = await fetch('api_ejercicios.php?nocache=' + Date.now(), { credentials: 'include', cache: 'no-store', headers: { 'Accept': 'application/json' } });
            const payload = await response.json();
            const techniques = Array.isArray(payload) ? payload : (Array.isArray(payload?.data) ? payload.data : []);
            renderTechniques(techniques);
            refreshBuilderTechSelects();
        } catch (e) {}
    }
    async function saveTechnique() {
        var nombre = document.getElementById('techNombre').value.trim();
        var slug = techMakeSlug(document.getElementById('techSlug').value.trim());
        var youtubeRaw = document.getElementById('techYoutubeUrl').value.trim();
        var youtubeId = techExtractYoutubeId(youtubeRaw);
        var desc = document.getElementById('techDescripcion').value;
        var pts = document.getElementById('techPuntosClave').value;
        var errs = document.getElementById('techErroresComunes').value;
        if (!nombre || !slug || !youtubeId) {
            if (typeof Swal !== 'undefined') {
                Swal.fire({ icon: 'error', title: 'Faltan datos', background: '#1a1a1a', color: '#fff' });
            } else {
                alert('Completa nombre, slug e ID de YouTube');
            }
            return;
        }
        try {
            var res = await fetch('api_ejercicios.php?action=save_exercise&nocache=' + Date.now(), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN, 'Accept': 'application/json' },
                credentials: 'include',
                body: JSON.stringify({
                    csrf: CSRF_TOKEN,
                    nombre: nombre,
                    slug: slug,
                    youtube: youtubeId,
                    youtube_raw: youtubeRaw,
                    descripcion: desc,
                    puntos_clave: pts,
                    errores_comunes: errs
                })
            });
            var payload = await res.json();
            if (!payload || !payload.success) {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({ icon: 'error', title: 'Error', text: (payload && payload.error) ? payload.error : 'No se pudo guardar', background: '#1a1a1a', color: '#fff' });
                } else {
                    alert('No se pudo guardar');
                }
                return;
            }
            if (typeof Swal !== 'undefined') {
                Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: 'Guardado', showConfirmButton: false, timer: 1400, background: '#1a1a1a', color: '#fff' });
            }
            await loadTechniquesLibrary();
        } catch (e) {}
    }
    async function deleteTechnique(slug, label) {
        if (!slug) return;
        var proceed = true;
        if (typeof Swal !== 'undefined') {
            var r = await Swal.fire({ title: '¿Eliminar técnica?', text: label || '', icon: 'warning', showCancelButton: true, confirmButtonColor: '#ef4444', cancelButtonColor: '#333', confirmButtonText: 'Eliminar', cancelButtonText: 'Cancelar', background: '#1a1a1a', color: '#fff' });
            proceed = r && r.isConfirmed;
        } else {
            proceed = confirm('¿Eliminar técnica ' + (label || slug) + '?');
        }
        if (!proceed) return;
        try {
            var res = await fetch('api_ejercicios.php?action=delete_exercise&nocache=' + Date.now(), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN, 'Accept': 'application/json' },
                credentials: 'include',
                body: JSON.stringify({ csrf: CSRF_TOKEN, slug: slug })
            });
            var payload = await res.json();
            if (!payload || !payload.success) {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({ icon: 'error', title: 'Error', text: (payload && payload.error) ? payload.error : 'No se pudo eliminar', background: '#1a1a1a', color: '#fff' });
                } else {
                    alert('No se pudo eliminar');
                }
                return;
            }
            if (typeof Swal !== 'undefined') {
                Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: 'Eliminado', showConfirmButton: false, timer: 1400, background: '#1a1a1a', color: '#fff' });
            }
            await loadTechniquesLibrary();
        } catch (e) {}
    }
    function editTechnique(ex) {
        document.getElementById('techNombre').value = ex.nombre || '';
        document.getElementById('techSlug').value = ex.slug || '';
        document.getElementById('techYoutubeUrl').value = ex.youtube_id || '';
        document.getElementById('techYoutubeId').value = ex.youtube_id || '';
        document.getElementById('techDescripcion').value = ex.descripcion || '';
        document.getElementById('techPuntosClave').value = ex.puntos_clave || '';
        document.getElementById('techErroresComunes').value = ex.errores_comunes || '';
        var view = document.getElementById('tecnicas-view');
        if (view && typeof view.scrollIntoView === 'function') view.scrollIntoView({ behavior: 'smooth', block: 'start' });
        updateTechPreview();
    }
    document.addEventListener('DOMContentLoaded', function() {
        var nombre = document.getElementById('techNombre');
        var slug = document.getElementById('techSlug');
        var ytUrl = document.getElementById('techYoutubeUrl');
        var ytId = document.getElementById('techYoutubeId');
        var btnSave = document.getElementById('btnSaveTechnique');
        var btnNew = document.getElementById('btnNewTechnique');
        if (nombre) nombre.addEventListener('input', function(){ if (slug) slug.value = techMakeSlug(nombre.value); });
        if (ytUrl) ytUrl.addEventListener('input', function(){ if (ytId) ytId.value = techExtractYoutubeId(ytUrl.value); updateTechPreview(); });
        if (btnSave) btnSave.addEventListener('click', function(){ saveTechnique(); });
        if (btnNew) btnNew.addEventListener('click', function(){ resetTechniqueForm(); });
        var params = new URLSearchParams(window.location.search);
        var v = params.get('view');
        loadTechniquesLibrary();
    });
    function updateTechPreview() {
        var ytUrl = document.getElementById('techYoutubeUrl');
        var img = document.getElementById('techPreviewImg');
        var wrap = document.getElementById('techPreviewWrap');
        if (!ytUrl || !img || !wrap) return;
        var id = techExtractYoutubeId(ytUrl.value);
        if (id) {
            img.src = 'https://i.ytimg.com/vi/' + encodeURIComponent(id) + '/hqdefault.jpg';
            wrap.style.display = 'block';
        } else {
            img.src = '';
            wrap.style.display = 'none';
        }
    }
</script>
</body>
</html>
