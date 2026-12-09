<?php
// Layout principal del panel de agente
// Header + sidebar fijos, contenido dinámico en $content
?>
<?php
$notifCount = 0;
$notifItems = [];
if (isset($mysqli) && $mysqli && isset($_SESSION['staff_id'])) {
    $sid = (int) $_SESSION['staff_id'];

    $cacheKey = 'notif_cache_' . $sid;
    $cacheTsKey = 'notif_cache_ts_' . $sid;
    $cacheTs = (int)($_SESSION[$cacheTsKey] ?? 0);
    if ($cacheTs > 0 && (time() - $cacheTs) < 10 && isset($_SESSION[$cacheKey]) && is_array($_SESSION[$cacheKey])) {
        $payload = $_SESSION[$cacheKey];
        $notifCount = (int)($payload['count'] ?? 0);
        $notifItems = is_array(($payload['items'] ?? null)) ? $payload['items'] : [];
    } else {
        $stmtN = $mysqli->prepare('SELECT COUNT(*) c FROM notifications WHERE staff_id = ? AND is_read = 0');
        if ($stmtN) {
            $stmtN->bind_param('i', $sid);
            if ($stmtN->execute()) {
                $notifCount = (int) (($stmtN->get_result()->fetch_assoc()['c'] ?? 0));
            }
        }

        $stmtL = $mysqli->prepare('SELECT id, message, type, related_id, created_at FROM notifications WHERE staff_id = ? AND is_read = 0 ORDER BY created_at DESC LIMIT 8');
        if ($stmtL) {
            $stmtL->bind_param('i', $sid);
            if ($stmtL->execute()) {
                $res = $stmtL->get_result();
                while ($row = $res->fetch_assoc()) {
                    $notifItems[] = $row;
                }
            }
        }

        $_SESSION[$cacheKey] = ['count' => $notifCount, 'items' => $notifItems];
        $_SESSION[$cacheTsKey] = time();
    }
}

// Verificar si el agente tiene tickets "En camino" o "En proceso" para habilitar tracking GPS
$hasEnCamino = false;
if (isset($mysqli) && $mysqli && isset($_SESSION['staff_id'])) {
    $sidEc = (int)$_SESSION['staff_id'];
    $eidEc = (int)($_SESSION['empresa_id'] ?? 1);
    $resEc = $mysqli->query("SELECT 1 FROM tickets WHERE staff_id = $sidEc AND status_id IN (2, 3) AND empresa_id = $eidEc AND closed IS NULL LIMIT 1");
    $hasEnCamino = ($resEc && $resEc->num_rows > 0);

    // Si no tiene tickets activos, limpiar ubicación huérfana (solo si la tabla existe)
    if (!$hasEnCamino && dbTableExists('staff_locations')) {
        $mysqli->query("DELETE FROM staff_locations WHERE staff_id = $sidEc");
    }
}

// Estado inicial del sidebar: persistido por cookie, sin auto-toggle al cargar páginas.
$sidebarCookieState = isset($_COOKIE['scp_sidebar_collapsed']) ? (string)$_COOKIE['scp_sidebar_collapsed'] : '';
$sidebarDefaultCollapsed = ($sidebarCookieState === 'collapsed');

$collapseSidebarMenu = false;
$menuKey = 'agent_sidebar_menu_seen_' . (int)($_SESSION['staff_id'] ?? 0);
if ((string)($_SESSION['sidebar_panel_mode'] ?? '') !== 'agent') {
    unset($_SESSION[$menuKey]);
    $_SESSION['sidebar_panel_mode'] = 'agent';
}
if (!isset($_SESSION[$menuKey])) {
    $_SESSION[$menuKey] = 1;
    $collapseSidebarMenu = true;
}

$allowExpandedGroups = (!$sidebarDefaultCollapsed && !$collapseSidebarMenu);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <script>
        window.HIDE_URLS = <?php echo defined('HIDE_URLS') && HIDE_URLS ? 'true' : 'false'; ?>;
        
        var originalPushState = history.pushState;
        var originalReplaceState = history.replaceState;
        
        function getMaskedUrl(url) {
            if (!window.HIDE_URLS || !url) return url;
            try {
                var a = document.createElement('a');
                a.href = url;
                var scpIndex = a.pathname.indexOf('/scp/');
                var basePath = scpIndex !== -1 ? a.pathname.substring(0, scpIndex + 5) : '/';
                return basePath + 'tickets.php#';
            } catch(e) { return url; }
        }
        
        history.pushState = function(state, title, url) {
            return originalPushState.call(history, state, title, getMaskedUrl(url));
        };
        
        history.replaceState = function(state, title, url) {
            return originalReplaceState.call(history, state, title, getMaskedUrl(url));
        };

        if (window.HIDE_URLS) {
            var currentActualUrl = window.location.pathname + window.location.search;
            var genericPage = 'tickets.php';
            var isGeneric = window.location.pathname.indexOf(genericPage) !== -1;
            
            var savedUrl = null;
            try { savedUrl = sessionStorage.getItem('scpCurrentUrl'); } catch(e) {}
            
            if (isGeneric && savedUrl && savedUrl.indexOf(genericPage) === -1) {
                var isReload = false;
                if (window.performance && window.performance.navigation) {
                    isReload = window.performance.navigation.type === 1;
                }
                if (isReload) {
                    window.location.replace(savedUrl);
                }
            } else if (!isGeneric) {
                try { sessionStorage.setItem('scpCurrentUrl', currentActualUrl); } catch(e) {}
            }
            
            try { originalReplaceState.call(history, { scpUrl: currentActualUrl }, '', getMaskedUrl(window.location.href)); } catch (e) {}
        }
    </script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#b91c1c">
    <link rel="manifest" href="<?php echo (defined('APP_URL') ? rtrim((string)APP_URL, '/') : ''); ?>/upload/manifest.json?v=3">
    <link rel="icon" type="image/x-icon" href="<?php echo (defined('APP_URL') ? rtrim((string)APP_URL, '/') : ''); ?>/publico/img/favicon.ico">
    <link rel="apple-touch-icon" href="<?php echo (defined('APP_URL') ? rtrim((string)APP_URL, '/') : ''); ?>/publico/img/pwa/apple-touch-icon-180x180.png?v=3">
    <title>Panel Agente - <?php echo APP_NAME; ?></title>
    <?php
    echo renderOpenGraphTags([
        'title'       => 'Panel de Gestión y Soporte Técnico',
        'description' => 'Sistema centralizado de helpdesk, administración de tickets y seguimiento de servicios técnicos.',
    ]);
    ?>
    <!-- Bootstrap CSS local (sin latencia CDN) -->
    <link rel="stylesheet" href="css/vendor/bootstrap.min.css">
    <!-- Bootstrap Icons local + font-display:swap -->
    <link rel="stylesheet" href="css/vendor/bootstrap-icons.css">
    <style>@font-face{font-family:"bootstrap-icons";src:url("css/vendor/fonts/bootstrap-icons.woff2") format("woff2"),url("css/vendor/fonts/bootstrap-icons.woff") format("woff");font-display:swap}</style>
    <link rel="stylesheet" href="css/scp.css?v=<?php echo (int)@filemtime(__DIR__ . '/../css/scp.css'); ?>">
    <?php require __DIR__ . '/../partials/route-css.inc.php'; ?>
    <link rel="stylesheet" href="css/dark.css?v=<?php echo (int)@filemtime(__DIR__ . '/../css/dark.css'); ?>">
</head>
<?php
// Leer preferencia de modo oscuro desde sesión (sin flash)
$isDarkMode = (string)($_SESSION['scp_dark_mode'] ?? '0') === '1';
?>
<?php $userActiveTab = (isset($currentRoute) && $currentRoute === 'users') ? (isset($_GET['t']) ? htmlspecialchars($_GET['t'], ENT_QUOTES, 'UTF-8') : 'tickets') : ''; ?>
<body class="scp-panel<?php echo $sidebarDefaultCollapsed ? ' sidebar-collapsed' : ''; ?><?php echo $isDarkMode ? ' dark-mode' : ''; ?>" data-panel="agent" data-sidebar-default="<?php echo $sidebarDefaultCollapsed ? 'collapsed' : 'expanded'; ?>" data-sidebar-first="<?php echo $collapseSidebarMenu ? '1' : '0'; ?>"<?php if ($userActiveTab !== ''): ?> data-user-active-tab="<?php echo $userActiveTab; ?>"<?php endif; ?>>
    <?php $showOverlay = !empty($_SESSION['show_agent_loading_overlay']); ?>
    <?php if ($showOverlay): ?>
        <style>
            #scp-agent-loading {
                position: fixed;
                inset: 0;
                background: rgba(9, 9, 11, 0.82);
                backdrop-filter: blur(8px);
                -webkit-backdrop-filter: blur(8px);
                display: flex;
                align-items: center;
                justify-content: center;
                z-index: 2500;
                padding: 18px;
            }
            #scp-agent-loading .box {
                width: min(520px, 92vw);
                padding: 26px 24px;
                border-radius: 18px;
                background: rgba(9, 9, 11, 0.65);
                border: 1px solid rgba(239, 68, 68, 0.2);
                box-shadow: 
                    0 25px 80px rgba(0, 0, 0, 0.75),
                    0 0 40px rgba(239, 68, 68, 0.08);
                color: #e5e7eb;
                font-family: system-ui,-apple-system,Segoe UI,Roboto,Ubuntu,Cantarell,Arial,sans-serif;
            }
            #scp-agent-loading .spin {
                width: 36px;
                height: 36px;
                border-radius: 50%;
                border: 3px solid rgba(255, 255, 255, 0.06);
                border-top-color: #ef4444;
                animation: scpAgentSpin .85s cubic-bezier(0.4, 0, 0.2, 1) infinite;
                margin: 0 0 16px;
            }
            #scp-agent-loading .t {
                font-weight: 800;
                letter-spacing: .01em;
                font-size: 18px;
                margin: 0 0 6px;
            }
            #scp-agent-loading .s {
                margin: 0 0 18px;
                opacity: .85;
                font-size: 13px;
            }
            #scp-agent-loading .bar {
                height: 6px;
                border-radius: 999px;
                background: rgba(255, 255, 255, 0.06);
                overflow: hidden;
            }
            #scp-agent-loading .bar>i {
                display: block;
                height: 100%;
                width: 30%;
                background: linear-gradient(90deg, #b91c1c, #ef4444, #f87171);
                border-radius: 999px;
                animation: scpAgentMv 1.05s ease-in-out infinite;
            }
            @keyframes scpAgentSpin { to { transform: rotate(360deg); } }
            @keyframes scpAgentMv { 0%{transform:translateX(-120%)}50%{transform:translateX(140%)}100%{transform:translateX(340%)} }
        </style>
        <div id="scp-agent-loading" aria-hidden="false">
            <div class="box">
                <div class="spin" aria-hidden="true"></div>
                <p class="t">Cargando panel...</p>
                <p class="s">Espera un momento, estamos preparando todo</p>
                <div class="bar" aria-hidden="true"><i></i></div>
            </div>
        </div>
        <script>
            (function(){
                function hide(){
                    var el = document.getElementById('scp-agent-loading');
                    if (!el) return;
                    el.style.opacity = '0';
                    el.style.transition = 'opacity 180ms ease';
                    window.setTimeout(function(){
                        if (el && el.parentNode) el.parentNode.removeChild(el);
                    }, 220);
                }
                window.addEventListener('load', function(){ hide(); }, { once: true });
                window.setTimeout(function(){ hide(); }, 15000);
            })();
        </script>
        <?php unset($_SESSION['show_agent_loading_overlay']); ?>
    <?php endif; ?>
    <!-- NAVBAR -->
    <nav class="navbar navbar-dark <?php echo !isset($_SESSION['staff_id']) ? 'd-none' : ''; ?>" style="position: fixed; top: 0; left: 0; width: 100%; z-index: 1001; flex-direction: column; align-items: stretch; padding: 0; height: 60px;">
        <div class="container-fluid d-flex flex-nowrap w-100 justify-content-between" style="padding-top: 8px; padding-bottom: 8px;">
            <div class="d-flex align-items-center gap-2">
                <button class="btn scp-menu-toggle px-1" id="scpSidebarToggle" type="button" aria-label="Alternar menú lateral" aria-expanded="<?php echo $sidebarDefaultCollapsed ? 'false' : 'true'; ?>" style="color: rgba(255,255,255,.9);">
                    <i class="bi bi-list" style="font-size: 1.4rem;"></i>
                </button>
                <span class="navbar-brand scp-brand-title m-0">Sistema de Tickets</span>
            </div>
            <div class="d-flex align-items-center gap-3">
                <div class="dropdown">
                    <button class="btn position-relative scp-notif-btn scp-notif-toggle <?php echo $notifCount > 0 ? 'has-new' : ''; ?>" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Notificaciones" aria-label="Notificaciones">
                        <i class="bi bi-bell"></i>
                        <?php if ($notifCount > 0): ?>
                            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                                <?php echo (int) $notifCount; ?>
                            </span>
                        <?php endif; ?>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end scp-notif-menu" id="scpNotifList">
                        <li>
                            <div class="scp-notif-head">
                                <div class="scp-notif-title">Notificaciones</div>
                                <div class="scp-notif-sub"><?php echo $notifCount > 0 ? ((int)$notifCount . ' nueva(s)') : 'Sin nuevas'; ?></div>
                            </div>
                        </li>
                        <li id="scpPushBannerLi" style="display:none;">
                            <div class="px-3 py-2 border-bottom bg-light bg-opacity-10 d-flex align-items-center justify-content-between" style="font-size:0.8rem;">
                                <span><i class="bi bi-phone me-1 text-primary"></i> Notificaciones al celular</span>
                                <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" id="scpEnablePushBtn" style="font-size:0.75rem;">Activar</button>
                            </div>
                        </li>
                        <li class="scp-notif-items-scroll">
                            <ul class="list-unstyled mb-0" id="scpNotifItemsContainer">
                                <?php if (empty($notifItems)): ?>
                                    <li id="scpNotifEmptyRow"><div class="scp-notif-empty">No tienes notificaciones nuevas.</div></li>
                                <?php else: ?>
                                    <?php foreach ($notifItems as $n): ?>
                                        <?php
                                        $t = (string)($n['type'] ?? 'general');
                                        $msgText = strtolower((string)($n['message'] ?? ''));
                                        $icon = 'bi-info-circle-fill';
                                        $accent = 'general';
                                        
                                        if (strpos($msgText, 'cerrado') !== false || strpos($msgText, 'resuelto') !== false || strpos($msgText, 'completado') !== false) {
                                            $icon = 'bi-check-circle-fill';
                                            $accent = 'success';
                                        } elseif (strpos($msgText, 'camino') !== false || strpos($msgText, 'proceso') !== false) {
                                            $icon = 'bi-car-front-fill';
                                            $accent = 'warning';
                                        } elseif (strpos($msgText, 'creado') !== false || strpos($msgText, 'nuevo') !== false || strpos($msgText, 'asignado') !== false) {
                                            $icon = 'bi-ticket-detailed-fill';
                                            $accent = 'ticket';
                                        } elseif (strpos($msgText, 'respondido') !== false || strpos($msgText, 'mensaje') !== false) {
                                            $icon = 'bi-chat-dots-fill';
                                            $accent = 'info';
                                        } elseif ($t === 'ticket_assigned') {
                                            $icon = 'bi-ticket-perforated';
                                            $accent = 'ticket';
                                        } elseif ($t === 'task_assigned') {
                                            $icon = 'bi-check2-square';
                                            $accent = 'task';
                                        }
                                        ?>
                                        <li>
                                            <a class="dropdown-item scp-notif-item" href="notification_read.php?id=<?php echo (int) $n['id']; ?>">
                                                <div class="scp-notif-icon <?php echo html($accent); ?>">
                                                    <i class="bi <?php echo html($icon); ?>"></i>
                                                </div>
                                                <div class="scp-notif-body">
                                                    <div class="scp-notif-msg"><?php echo html((string)($n['message'] ?? 'Notificación')); ?></div>
                                                    <div class="scp-notif-time"><?php echo html(formatDate($n['created_at'] ?? null)); ?></div>
                                                </div>
                                            </a>
                                        </li>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </ul>
                        </li>
                        <li class="scp-notif-footer">
                            <button type="button" class="scp-notif-btn-all" id="scpMarkAllRead" <?php echo empty($notifItems) ? 'disabled' : ''; ?>>
                                <i class="bi bi-check-all"></i> Marcar todas como leídas
                            </button>
                        </li>
                    </ul>
                </div>

                <?php $roleName = function_exists('getCurrentStaffRoleName') ? (string)getCurrentStaffRoleName() : (string)($staff['role'] ?? ''); ?>
                <?php if (roleHasPermission('admin.access')): ?>
                    <a href="settings.php?t=pages" class="scp-admin-pill scp-admin-pill-lg d-none d-md-inline-flex">Administrador</a>
                <?php endif; ?>
                <div class="dropdown">
                    <?php
                    $staffName = (string)($staff['name'] ?? '');
                    $parts = preg_split('/\s+/', trim($staffName));
                    $i1 = strtoupper((string)($parts[0][0] ?? ''));
                    $i2 = '';
                    if (count($parts) > 1) {
                        $i2 = strtoupper((string)($parts[1][0] ?? ''));
                    } elseif (strlen($staffName) > 1) {
                        $i2 = strtoupper(substr($staffName, 1, 1));
                    }
                    $initials = trim($i1 . $i2);
                    if ($initials === '') {
                        $initials = 'U';
                    }
                    ?>
                    <button class="dropdown-toggle scp-profile-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Perfil de usuario">
                        <span class="scp-profile-avatar" aria-hidden="true"><?php echo html($initials); ?></span>
                        <span class="scp-profile-name"><?php echo html($staffName !== '' ? $staffName : 'Perfil'); ?></span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end scp-profile-menu">
                        <li><a class="dropdown-item" href="profile.php"><i class="bi bi-person"></i>Mi perfil</a></li>
                        <?php if (roleHasPermission('admin.access')): ?>
                            <li class="d-md-none">
                                <a class="dropdown-item" href="settings.php?t=pages"><i class="bi bi-gear"></i>Administrador</a>
                            </li>
                        <?php endif; ?>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item text-danger" href="logout.php"><i class="bi bi-box-arrow-right"></i>Desconectar</a></li>
                    </ul>
                </div>
            </div>
        </div>
    </nav>

    <!-- LAYOUT PRINCIPAL -->
    <div class="layout <?php echo !isset($_SESSION['staff_id']) ? 'p-0 m-0' : ''; ?>" style="<?php echo !isset($_SESSION['staff_id']) ? 'padding-left:0 !important; margin-top:0 !important;' : ''; ?>">
        <!-- SIDEBAR LATERAL -->
        <aside class="sidebar <?php echo !isset($_SESSION['staff_id']) ? 'd-none' : ''; ?>">
            <div class="sidebar-logo">
                <span class="icon sidebar-brand-logo">
                    <?php $brandLogo = (string)getCompanyLogoUrl('publico/img/vigitec-logo.webp'); ?>
                    <img src="<?php echo html($brandLogo); ?>" alt="Vigitec Panama" />
                </span>
                <span class="sidebar-brand-collapsed-mark" aria-hidden="true">//</span>
            </div>

            <div class="sidebar-section">
                <div class="sidebar-section-title">Principal</div>
                <ul class="sidebar-nav">
                    <li class="sidebar-group">
                        <?php
                        $canViewDirectory = roleHasPermission('agent.directory');
                        $isPanelRoute = in_array($currentRoute, ['dashboard', 'mapa'], true)
                            || ($currentRoute === 'directory' && $canViewDirectory);
                        $expandPanel = ($isPanelRoute && $allowExpandedGroups);
                        ?>
                        <button type="button"
                                class="sidebar-link sidebar-toggle <?php echo $expandPanel ? 'active expanded' : ''; ?>"
                                data-subnav="panel-subnav" aria-controls="panel-subnav" aria-expanded="<?php echo $expandPanel ? 'true' : 'false'; ?>">
                            <span class="icon">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M4 12L11 5L18 12V19H4V12Z" stroke="<?php echo $expandPanel ? '#ffffff' : '#9ca3af'; ?>" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </span>
                            Panel de control
                            <span class="arrow">
                                <svg width="12" height="12" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M7 5L12 10L7 15" stroke="<?php echo $expandPanel ? '#ffffff' : '#9ca3af'; ?>" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </span>
                        </button>
                        <ul id="panel-subnav" class="sidebar-subnav <?php echo $expandPanel ? 'open' : ''; ?>">
                            <li>
                                <a href="dashboard.php" class="sidebar-link <?php echo $currentRoute === 'dashboard' ? 'active' : ''; ?>">
                                    <span class="icon">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <rect x="4" y="4" width="16" height="16" rx="3" stroke="<?php echo $currentRoute === 'dashboard' ? '#ffffff' : '#64748b'; ?>" stroke-width="1.6"/>
                                            <path d="M9 12L11 14L15 10" stroke="<?php echo $currentRoute === 'dashboard' ? '#ffffff' : '#64748b'; ?>" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                        </svg>
                                    </span>
                                    Resumen
                                </a>
                            </li>
                            <?php if ($canViewDirectory): ?>
                            <li>
                                <a href="directory.php" class="sidebar-link <?php echo $currentRoute === 'directory' ? 'active' : ''; ?>">
                                    <span class="icon">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <path d="M5 5H14L19 10V19H5V5Z" stroke="<?php echo $currentRoute === 'directory' ? '#ffffff' : '#64748b'; ?>" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                                            <path d="M9 13H15" stroke="<?php echo $currentRoute === 'directory' ? '#ffffff' : '#64748b'; ?>" stroke-width="1.6" stroke-linecap="round"/>
                                        </svg>
                                    </span>
                                    Directorio del agente
                                </a>
                            </li>
                            <?php endif; ?>
                            <?php
                            $canViewMap = roleHasPermission('agent.map');
                            if ($canViewMap):
                            ?>
                            <li>
                                <a href="mapa.php" class="sidebar-link <?php echo $currentRoute === 'mapa' ? 'active' : ''; ?>">
                                    <span class="icon">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7z" stroke="<?php echo $currentRoute === 'mapa' ? '#ffffff' : '#64748b'; ?>" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                                            <circle cx="12" cy="9" r="2.5" stroke="<?php echo $currentRoute === 'mapa' ? '#ffffff' : '#64748b'; ?>" stroke-width="1.6"/>
                                        </svg>
                                    </span>
                                    Mapa de agentes
                                </a>
                            </li>
                            <?php endif; ?>
                        </ul>
                    </li>
                    <li class="sidebar-group">
                        <?php
                        $isTicketsRoute = in_array($currentRoute, ['tickets', 'reportes', 'informes_jefes']);
                        $ticketsSidebarFilter = (string)($_GET['filter'] ?? '');
                        $isTicketsBillingPendingNav = ($currentRoute === 'tickets' && $ticketsSidebarFilter === 'billing_pending');
                        $isTicketsDetailsNav = ($currentRoute === 'tickets' && !$isTicketsBillingPendingNav);
                        $expandTickets = ($isTicketsRoute && $allowExpandedGroups);
                        ?>
                        <button type="button"
                                class="sidebar-link sidebar-toggle <?php echo $expandTickets ? 'active expanded' : ''; ?>"
                                data-subnav="tickets-subnav" aria-controls="tickets-subnav" aria-expanded="<?php echo $expandTickets ? 'true' : 'false'; ?>">
                            <span class="icon">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <rect x="4" y="4" width="16" height="16" rx="2" stroke="<?php echo $expandTickets ? '#ffffff' : '#9ca3af'; ?>" stroke-width="1.8"/>
                                    <path d="M8 8H16" stroke="<?php echo $expandTickets ? '#ffffff' : '#9ca3af'; ?>" stroke-width="1.8" stroke-linecap="round"/>
                                    <path d="M8 13H13" stroke="<?php echo $expandTickets ? '#ffffff' : '#9ca3af'; ?>" stroke-width="1.8" stroke-linecap="round"/>
                                </svg>
                            </span>
                            Tickets
                            <span class="arrow">
                                <svg width="12" height="12" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M7 5L12 10L7 15" stroke="<?php echo $expandTickets ? '#ffffff' : '#9ca3af'; ?>" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </span>
                        </button>
                        <ul id="tickets-subnav" class="sidebar-subnav <?php echo $expandTickets ? 'open' : ''; ?>">
                            <li>
                                <a href="tickets.php" class="sidebar-link <?php echo $isTicketsDetailsNav ? 'active' : ''; ?>">
                                    <span class="icon">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <rect x="2" y="4" width="20" height="16" rx="2" stroke="<?php echo $isTicketsDetailsNav ? '#ffffff' : '#64748b'; ?>" stroke-width="1.6"/>
                                            <path d="M7 9H17M7 14H13" stroke="<?php echo $isTicketsDetailsNav ? '#ffffff' : '#64748b'; ?>" stroke-width="1.6" stroke-linecap="round"/>
                                        </svg>
                                    </span>
                                    Detalles
                                </a>
                            </li>
                            <?php
                            $canViewReports = roleHasPermission('ticket.reports');
                            if ($canViewReports):
                            ?>
                            <li>
                                <a href="tickets.php?filter=billing_pending" class="sidebar-link <?php echo $isTicketsBillingPendingNav ? 'active' : ''; ?>">
                                    <span class="icon">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <circle cx="12" cy="12" r="9" stroke="<?php echo $isTicketsBillingPendingNav ? '#ffffff' : '#64748b'; ?>" stroke-width="1.6"/>
                                            <path d="M12 7v5l3 2" stroke="<?php echo $isTicketsBillingPendingNav ? '#ffffff' : '#64748b'; ?>" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                                        </svg>
                                    </span>
                                    Por facturar
                                </a>
                                                      <li>
                                <a href="reporte_tickets.php" class="sidebar-link <?php echo $currentRoute === 'reportes' ? 'active' : ''; ?>">
                                    <span class="icon">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <path d="M4 19v-4m4 4v-8m4 8v-6m4 6v-10" stroke="<?php echo $currentRoute === 'reportes' ? '#ffffff' : '#64748b'; ?>" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                                        </svg>
                                    </span>
                                    Hoja de reporte
                                </a>
                            </li>
                            <?php endif; ?>
                        </ul>
                    </li>
                    <?php if (roleHasPermission('quote.view')): ?>
                    <li class="sidebar-group">
                        <a href="cotizaciones.php" class="sidebar-link <?php echo ($currentRoute === 'cotizaciones') ? 'active' : ''; ?>">
                            <span class="icon">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8l-6-6z" stroke="<?php echo ($currentRoute === 'cotizaciones') ? '#ffffff' : '#9ca3af'; ?>" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                    <path d="M14 2v6h6" stroke="<?php echo ($currentRoute === 'cotizaciones') ? '#ffffff' : '#9ca3af'; ?>" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                    <path d="M16 13H8" stroke="<?php echo ($currentRoute === 'cotizaciones') ? '#ffffff' : '#9ca3af'; ?>" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                    <path d="M16 17H8" stroke="<?php echo ($currentRoute === 'cotizaciones') ? '#ffffff' : '#9ca3af'; ?>" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                    <path d="M10 9H8" stroke="<?php echo ($currentRoute === 'cotizaciones') ? '#ffffff' : '#9ca3af'; ?>" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </span>
                            Reporte
                        </a>
                    </li>
                    <?php endif; ?>
                    <?php if (roleHasPermission('requisitions.view')): ?>
                    <li class="sidebar-group">
                        <a href="requisitions.php" class="sidebar-link <?php echo ($currentRoute === 'requisitions') ? 'active' : ''; ?>">
                            <span class="icon">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z" stroke="<?php echo ($currentRoute === 'requisitions') ? '#ffffff' : '#9ca3af'; ?>" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                    <path d="M3.27 6.96L12 12.01l8.73-5.05" stroke="<?php echo ($currentRoute === 'requisitions') ? '#ffffff' : '#9ca3af'; ?>" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                    <path d="M12 22.08V12" stroke="<?php echo ($currentRoute === 'requisitions') ? '#ffffff' : '#9ca3af'; ?>" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </span>
                            Inventario
                        </a>
                    </li>
                    <?php endif; ?>
                    <?php
                    $canViewUsers = roleHasPermission('user.view');
                    $canViewOrgs = roleHasPermission('org.view');
                    if ($canViewUsers || $canViewOrgs):
                    ?>
                    <li class="sidebar-group">
                        <?php
                        $isUsersRoute = in_array($currentRoute, ['users', 'orgs']);
                        $expandUsers = ($isUsersRoute && $allowExpandedGroups);
                        ?>
                        <button type="button"
                                class="sidebar-link sidebar-toggle <?php echo $expandUsers ? 'active expanded' : ''; ?>"
                                data-subnav="users-subnav" aria-controls="users-subnav" aria-expanded="<?php echo $expandUsers ? 'true' : 'false'; ?>">
                            <span class="icon">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <circle cx="9" cy="8" r="3" stroke="<?php echo $expandUsers ? '#ffffff' : '#9ca3af'; ?>" stroke-width="1.8"/>
                                    <path d="M4 19C4.6 16 6.5 14.5 9 14.5C11.5 14.5 13.4 16 14 19" stroke="<?php echo $expandUsers ? '#ffffff' : '#9ca3af'; ?>" stroke-width="1.8" stroke-linecap="round"/>
                                    <circle cx="17" cy="8" r="2.5" stroke="<?php echo $expandUsers ? '#ffffff' : '#9ca3af'; ?>" stroke-width="1.6"/>
                                </svg>
                            </span>
                            Usuarios
                            <span class="arrow">
                                <svg width="12" height="12" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M7 5L12 10L7 15" stroke="<?php echo $expandUsers ? '#ffffff' : '#9ca3af'; ?>" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </span>
                        </button>
                        <ul id="users-subnav" class="sidebar-subnav <?php echo $expandUsers ? 'open' : ''; ?>">
                            <?php if ($canViewUsers): ?>
                            <li>
                                <a href="users.php" class="sidebar-link <?php echo $currentRoute === 'users' ? 'active' : ''; ?>">
                                    <span class="icon">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <circle cx="9" cy="8" r="2.5" stroke="<?php echo $currentRoute === 'users' ? '#ffffff' : '#64748b'; ?>" stroke-width="1.6"/>
                                            <path d="M4 19C4.6 16 6.5 14.5 9 14.5C11.5 14.5 13.4 16 14 19" stroke="<?php echo $currentRoute === 'users' ? '#ffffff' : '#64748b'; ?>" stroke-width="1.6" stroke-linecap="round"/>
                                            <circle cx="17" cy="8" r="2" stroke="<?php echo $currentRoute === 'users' ? '#ffffff' : '#64748b'; ?>" stroke-width="1.6"/>
                                        </svg>
                                    </span>
                                    Directorio usuarios
                                </a>
                            </li>
                            <?php endif; ?>
                            <?php if ($canViewOrgs): ?>
                            <li>
                                <a href="orgs.php" class="sidebar-link <?php echo $currentRoute === 'orgs' ? 'active' : ''; ?>">
                                    <span class="icon">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <rect x="4" y="8" width="16" height="10" rx="2" stroke="<?php echo $currentRoute === 'orgs' ? '#ffffff' : '#64748b'; ?>" stroke-width="1.6"/>
                                            <path d="M9 8V6C9 4.89543 9.89543 4 11 4H13C14.1046 4 15 4.89543 15 6V8" stroke="<?php echo $currentRoute === 'orgs' ? '#ffffff' : '#64748b'; ?>" stroke-width="1.6" stroke-linecap="round"/>
                                        </svg>
                                    </span>
                                    Organizaciones
                                </a>
                            </li>
                            <?php endif; ?>
                        </ul>
                    </li>
                    <?php endif; ?>
                    <?php if (roleHasAnyPermissionPrefix('task.')): ?>
                    <li>
                        <a href="tasks.php" class="sidebar-link <?php echo $currentRoute === 'tasks' ? 'active' : ''; ?>">
                            <span class="icon">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <rect x="4" y="5" width="16" height="14" rx="2" stroke="<?php echo $currentRoute === 'tasks' ? '#ffffff' : '#9ca3af'; ?>" stroke-width="1.8"/>
                                    <path d="M4 9H20" stroke="<?php echo $currentRoute === 'tasks' ? '#ffffff' : '#9ca3af'; ?>" stroke-width="1.8" stroke-linecap="round"/>
                                </svg>
                            </span>
                            Tareas
                        </a>
                    </li>
                    <?php endif; ?>
                    <li>
                        <a href="profile.php" class="sidebar-link <?php echo $currentRoute === 'profile' ? 'active' : ''; ?>">
                            <span class="icon">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <circle cx="12" cy="8" r="3" stroke="<?php echo $currentRoute === 'profile' ? '#ffffff' : '#9ca3af'; ?>" stroke-width="1.8"/>
                                    <path d="M6 19C6.6 16.5 8.8 15 12 15C15.2 15 17.4 16.5 18 19" stroke="<?php echo $currentRoute === 'profile' ? '#ffffff' : '#9ca3af'; ?>" stroke-width="1.8" stroke-linecap="round"/>
                                </svg>
                            </span>
                            Mi perfil
                        </a>
                    </li>
                    <?php if (roleHasPermission('stats.view')): ?>
                    <li>
                        <a href="statics.php" class="sidebar-link <?php echo $currentRoute === 'statistics' ? 'active' : ''; ?>">
                            <span class="icon">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M5 19V10" stroke="<?php echo $currentRoute === 'statistics' ? '#ffffff' : '#9ca3af'; ?>" stroke-width="1.8" stroke-linecap="round"/>
                                    <path d="M10 19V5" stroke="<?php echo $currentRoute === 'statistics' ? '#ffffff' : '#9ca3af'; ?>" stroke-width="1.8" stroke-linecap="round"/>
                                    <path d="M15 19V13" stroke="<?php echo $currentRoute === 'statistics' ? '#ffffff' : '#9ca3af'; ?>" stroke-width="1.8" stroke-linecap="round"/>
                                    <path d="M20 19V8" stroke="<?php echo $currentRoute === 'statistics' ? '#ffffff' : '#9ca3af'; ?>" stroke-width="1.8" stroke-linecap="round"/>
                                </svg>
                            </span>
                            Estadísticas
                        </a>
                    </li>
                    <?php endif; ?>
                </ul>
            </div>

            <div class="sidebar-section">
                <div class="sidebar-section-title">Configuración</div>
                <ul class="sidebar-nav">
                    <li>
                        <a href="logout.php" class="sidebar-link">
                            <span class="icon">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M10 5H5V19H10" stroke="#f87171" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                                    <path d="M15 9L19 12L15 15" stroke="#f87171" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                                    <path d="M19 12H9" stroke="#f87171" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </span>
                            Salir
                        </a>
                    </li>
                </ul>
            </div>
        </aside>
        <div id="scpSidebarFlyout" class="sidebar-flyout" aria-hidden="true"></div>

        <!-- ZONA PRINCIPAL (contenido dinámico) -->
        <main class="main-shell <?php echo !isset($_SESSION['staff_id']) ? 'p-0 m-0 w-100' : ''; ?>" style="<?php echo !isset($_SESSION['staff_id']) ? 'margin-left:0 !important; width:100% !important;' : ''; ?>">
            <div class="container-main <?php echo !isset($_SESSION['staff_id']) ? 'p-0 m-0 mw-100' : ''; ?>">
                <?php if ((int)($_SESSION['read_only'] ?? 0) === 1): ?>
                    <?php $roMsg = (string)($_SESSION['read_only_reason'] ?? 'Pago vencido. Comuníquese con Vigitec Panamá.'); ?>
                    <div class="alert alert-warning" role="alert" data-alert-static="1">
                        <i class="bi bi-exclamation-triangle me-2"></i><strong>Modo lectura:</strong> <?php echo html($roMsg); ?>
                    </div>
                <?php endif; ?>
                <?php require_once __DIR__ . '/../../../includes/global_toast.php'; ?>
                <div id="scpMainContent">
                    <?php echo $content; ?>
                </div>
            </div>
        </main>
    </div>

    <div class="text-muted scp-footer-brand" style="font-size: 0.85rem; padding: 14px 10px; text-align: center; width: 100%; display: block;">
        &copy; VigitecPanama
    </div>

    <!-- Notificación Emergente Personalizada -->
    <style>
        .scp-custom-notif {
            position: fixed;
            top: 75px; /* Debajo del header */
            right: -450px;
            width: 340px;
            background: #1e293b;
            color: white;
            border: 1px solid rgba(255,255,255,0.1);
            border-radius: 14px;
            padding: 16px;
            z-index: 3000;
            box-shadow: 0 20px 40px rgba(0,0,0,0.4);
            transition: all 0.5s cubic-bezier(0.68, -0.55, 0.265, 1.55);
            display: flex;
            flex-direction: column;
            gap: 12px;
            backdrop-filter: blur(10px);
        }
        .scp-custom-notif.active {
            right: 20px;
        }
        .scp-custom-notif .n-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 1px solid rgba(255,255,255,0.1);
            padding-bottom: 8px;
        }
        .scp-custom-notif .n-title {
            font-weight: 700;
            font-size: 0.9rem;
            color: #60a5fa;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .scp-custom-notif .n-msg {
            font-size: 1rem;
            font-weight: 500;
            line-height: 1.4;
        }
        .scp-custom-notif .n-btn {
            background: #3b82f6;
            color: white !important;
            text-decoration: none !important;
            padding: 8px;
            border-radius: 8px;
            text-align: center;
            font-weight: 600;
            font-size: 0.85rem;
            transition: background 0.2s;
        }
        .scp-custom-notif .n-btn:hover { background: #2563eb; color: white !important; text-decoration: none !important; }
        .scp-custom-notif.success .n-title { color: #22c55e; }
        .scp-custom-notif.success .n-btn { background: #22c55e; color: white !important; text-decoration: none !important; }
        .scp-custom-notif.success .n-btn:hover { background: #16a34a; color: white !important; text-decoration: none !important; }
        .scp-custom-notif.warning .n-title { color: #f59e0b; }
        .scp-custom-notif.warning .n-btn { background: #f59e0b; color: #fff !important; text-decoration: none !important; }
        .scp-custom-notif.warning .n-btn:hover { background: #d97706; color: #fff !important; text-decoration: none !important; }
        .scp-custom-notif.ticket .n-title { color: #ef4444; }
        .scp-custom-notif.ticket .n-btn { background: #ef4444; color: white !important; text-decoration: none !important; }
        .scp-custom-notif.ticket .n-btn:hover { background: #dc2626; color: white !important; text-decoration: none !important; }
        .scp-custom-notif.info .n-title { color: #3b82f6; }
        .scp-custom-notif.info .n-btn { background: #3b82f6; color: white !important; text-decoration: none !important; }
        .scp-custom-notif.info .n-btn:hover { background: #2563eb; color: white !important; text-decoration: none !important; }
        .scp-custom-notif.proceso .n-title { color: #8b5cf6; }
        .scp-custom-notif.proceso .n-btn { background: #8b5cf6; color: white !important; text-decoration: none !important; }
        .scp-custom-notif.proceso .n-btn:hover { background: #7c3aed; color: white !important; text-decoration: none !important; }
        .scp-custom-notif .n-close {
            background: none;
            border: none;
            color: rgba(255,255,255,0.5);
            cursor: pointer;
            padding: 0 4px;
        }
    </style>
    <div id="customPopNotif" class="scp-custom-notif info">
        <div class="n-header">
            <span class="n-title"><i id="customPopIcon" class="bi bi-info-circle-fill"></i> <span id="customPopTitleText">Actualización</span></span>
            <button class="n-close" onclick="document.getElementById('customPopNotif').classList.remove('active')">&times;</button>
        </div>
        <div id="customPopMsg" class="n-msg"></div>
        <a id="customPopLink" href="#" class="n-btn">Ver solicitud</a>
    </div>

    <script src="js/vendor/bootstrap.bundle.min.js"></script>
    <script src="js/scp.js"></script>
    <script src="js/spa-nav.js?v=<?php echo (int)@filemtime(__DIR__ . '/../js/spa-nav.js'); ?>"></script>
    <script>
        // Inicializar objeto de audio global para evadir políticas de Autoplay del navegador
        window.scpNotificationAudio = new Audio('../../publico/audio/notification.mp3');
        window.scpNotificationAudio.volume = 0.4;

        // Desbloquear el audio en la primera interacción (click, keydown o touch)
        (function() {
            var unlock = function() {
                if (window.scpNotificationAudio) {
                    var originalVolume = window.scpNotificationAudio.volume;
                    window.scpNotificationAudio.volume = 0;
                    window.scpNotificationAudio.play().then(function() {
                        window.scpNotificationAudio.pause();
                        window.scpNotificationAudio.currentTime = 0;
                        window.scpNotificationAudio.volume = originalVolume;
                    }).catch(function(e) {
                        window.scpNotificationAudio.volume = originalVolume;
                        console.log('Audio unlock failed:', e);
                    });
                }
                document.removeEventListener('click', unlock);
                document.removeEventListener('keydown', unlock);
                document.removeEventListener('touchstart', unlock);
            };
            document.addEventListener('click', unlock);
            document.addEventListener('keydown', unlock);
            document.addEventListener('touchstart', unlock);
        })();

        window.showNoPermissionAlert = function(action) {
            if (typeof showGlobalToast === 'function') {
                showGlobalToast('No tienes permisos para ' + action + '.', 'error');
            } else {
                alert('No tienes permisos para ' + action + '.');
            }
        };

        // Botón "Marcar todas como leídas" en notificaciones
        (function(){
            var btn = document.getElementById('scpMarkAllRead');
            if (!btn) return;
            
            btn.addEventListener('click', function(ev){
                ev.preventDefault();
                ev.stopPropagation();
                if (btn.disabled) return;
                
                // Limpiar UI inmediatamente
                var badge = document.querySelector('.scp-notif-btn .badge');
                if (badge) badge.remove();
                
                // Cambiar badge del botón campana
                var bellBtn = document.querySelector('.scp-notif-btn');
                if (bellBtn) bellBtn.classList.remove('has-new');
                
                // Vaciar lista y mostrar mensaje vacío
                var menu = btn.closest('.scp-notif-menu');
                var items = menu ? menu.querySelectorAll('li:not(:first-child):not(.scp-notif-footer)') : [];
                items.forEach(function(item){ item.remove(); });
                
                // Agregar mensaje vacío
                var emptyLi = document.createElement('li');
                emptyLi.innerHTML = '<div class="scp-notif-empty">No tienes notificaciones nuevas.</div>';
                if (menu) {
                    var footer = menu.querySelector('.scp-notif-footer');
                    if (footer) {
                        menu.insertBefore(emptyLi, footer);
                    } else {
                        menu.appendChild(emptyLi);
                    }
                }
                
                // Actualizar contador en header
                var sub = menu ? menu.querySelector('.scp-notif-sub') : null;
                if (sub) sub.textContent = 'Sin nuevas';
                
                // Desactivar botón
                btn.disabled = true;
                btn.innerHTML = '<i class="bi bi-check-lg"></i> ¡Listo!';
                
                // Enviar petición en segundo plano (sin recargar)
                var url = window.location.pathname.replace(/\/[^\/]*$/, '') + '/notifications_mark_all_read.php';
                fetch(url, {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                        'Cache-Control': 'no-cache'
                    }
                }).catch(function(){});
            });
        })();

        window.addEventListener('DOMContentLoaded', function(){
            var alerts = document.querySelectorAll('.alert.alert-dismissible.fade.show:not(.d-none)');
            if (!alerts || !alerts.length) return;
            alerts.forEach(function(el){
                var isPermanent = el.hasAttribute('data-alert-static') || el.getAttribute('data-static') === '1';
                var id = (el.getAttribute('id') || '');
                if (id && /ClientError$/i.test(id)) return;
                if (isPermanent) return;
                window.setTimeout(function(){
                    try {
                        if (typeof bootstrap !== 'undefined' && bootstrap.Alert) {
                            var bsAlert = bootstrap.Alert.getOrCreateInstance(el);
                            if (bsAlert) {
                                el.style.transition = 'opacity 0.6s ease, transform 0.4s ease';
                                el.style.opacity = '0';
                                el.style.transform = 'translateY(-10px)';
                                window.setTimeout(function() { bsAlert.close(); }, 600);
                            }
                        } else {
                            el.classList.remove('show');
                            window.setTimeout(function(){ if (el && el.parentNode) el.parentNode.removeChild(el); }, 250);
                        }
                    } catch (e) {}
                }, 3500);
            });
        });
    </script>
    <?php require __DIR__ . '/../partials/route-scripts.inc.php'; ?>
    <?php
    $maxLoadedId = 0;
    if (isset($notifItems) && is_array($notifItems) && !empty($notifItems)) {
        $maxLoadedId = max(array_column($notifItems, 'id'));
    }
    ?>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var lastNotifId = <?php echo (int)$maxLoadedId; ?>;
            var pollInterval = 6000; // 6 segundos
            var popEl = document.getElementById('customPopNotif');

            console.log('Sistema de notificaciones iniciado. ID base:', lastNotifId);

            function updateBellBadge(count) {
                var btn = document.querySelector('.scp-notif-btn');
                var sub = document.querySelector('.scp-notif-sub');
                if (!btn) return;

                if (count > 0) {
                    btn.classList.add('has-new');
                    var badge = btn.querySelector('.badge');
                    if (!badge) {
                        badge = document.createElement('span');
                        badge.className = 'position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger';
                        btn.appendChild(badge);
                    }
                    badge.textContent = count;
                    if (sub) sub.textContent = count + ' nueva(s)';
                } else {
                    btn.classList.remove('has-new');
                    var badge = btn.querySelector('.badge');
                    if (badge) badge.remove();
                    if (sub) sub.textContent = 'Sin nuevas';
                }
            }

            function addNotificationToDropdown(n) {
                var list = document.getElementById('scpNotifList');
                var empty = document.getElementById('scpNotifEmptyRow');
                if (!list) return;

                if (empty) empty.style.display = 'none';
                
                var btnMark = document.getElementById('scpMarkAllRead');
                if (btnMark) btnMark.disabled = false;

                var container = document.getElementById('scpNotifItemsContainer');
                if (!container) return;

                var li = document.createElement('li');
                li.className = 'new-notif-dynamic';
                
                var msgText = (n.message || '').toLowerCase();
                var icon = 'bi-info-circle-fill';
                var accent = 'general';

                if (msgText.includes('cerrado') || msgText.includes('resuelto') || msgText.includes('completado')) {
                    icon = 'bi-check-circle-fill';
                    accent = 'success';
                } else if (msgText.includes('camino')) {
                    icon = 'bi-car-front-fill';
                    accent = 'warning';
                } else if (msgText.includes('proceso')) {
                    icon = 'bi-gear-fill';
                    accent = 'proceso';
                } else if (msgText.includes('creado') || msgText.includes('nuevo') || msgText.includes('asignado')) {
                    icon = 'bi-ticket-detailed-fill';
                    accent = 'ticket';
                } else if (msgText.includes('respondido') || msgText.includes('mensaje')) {
                    icon = 'bi-chat-dots-fill';
                    accent = 'info';
                } else if (n.type === 'ticket_assigned') {
                    icon = 'bi-ticket-perforated';
                    accent = 'ticket';
                } else if (n.type === 'task_assigned') {
                    icon = 'bi-check2-square';
                    accent = 'task';
                }

                li.innerHTML = `
                    <a class="dropdown-item scp-notif-item" href="notification_read.php?id=${n.id}">
                        <div class="scp-notif-icon ${accent}">
                            <i class="bi ${icon}"></i>
                        </div>
                        <div class="scp-notif-body">
                            <div class="scp-notif-msg">${n.message}</div>
                            <div class="scp-notif-time">Justo ahora</div>
                        </div>
                    </a>
                `;

                container.prepend(li);
            }

            function showNotificationToast(n) {
                if (!popEl) return;
                var msgEl = document.getElementById('customPopMsg');
                var linkEl = document.getElementById('customPopLink');
                var iconEl = document.getElementById('customPopIcon');
                var titleTextEl = document.getElementById('customPopTitleText');

                var msgText = (n.message || '').toLowerCase();
                var icon = 'bi-info-circle-fill';
                var accent = 'info';
                var title = 'Notificación';

                if (msgText.includes('cerrado') || msgText.includes('resuelto') || msgText.includes('completado')) {
                    icon = 'bi-check-circle-fill'; title = 'Completado'; accent = 'success';
                } else if (msgText.includes('camino')) {
                    icon = 'bi-car-front-fill'; title = 'En Camino'; accent = 'warning';
                } else if (msgText.includes('proceso')) {
                    icon = 'bi-gear-fill'; title = 'En Proceso'; accent = 'proceso';
                } else if (msgText.includes('creado') || msgText.includes('nuevo') || msgText.includes('asignado')) {
                    icon = 'bi-ticket-detailed-fill'; title = 'Nuevo Ticket'; accent = 'ticket';
                } else if (msgText.includes('respondido') || msgText.includes('mensaje')) {
                    icon = 'bi-chat-dots-fill'; title = 'Nuevo Mensaje'; accent = 'info';
                }

                if (msgEl) msgEl.textContent = n.message || 'Nueva notificación';
                if (linkEl) linkEl.href = 'notification_read.php?id=' + n.id;
                if (iconEl) iconEl.className = 'bi ' + icon;
                if (titleTextEl) titleTextEl.textContent = title;

                popEl.className = 'scp-custom-notif ' + accent + ' active';
                
                // Auto ocultar después de 12 segundos
                window.setTimeout(function() {
                    popEl.classList.remove('active');
                }, 12000);

                // Notificación nativa (celular / escritorio)
                triggerNativePhoneNotification(title, n.message || "Nueva notificación", 'notification_read.php?id=' + n.id);

            }

            // Reproducir sonido UNA sola vez (se llama desde pollNotifications, no por cada notif)
            function playNotificationSound() {
                try {
                    if (window.scpNotificationAudio) {
                        // Detener cualquier reproducción en curso
                        window.scpNotificationAudio.pause();
                        window.scpNotificationAudio.currentTime = 0;
                        window.scpNotificationAudio.play().catch(function(e){
                            console.log('Audio play blocked or failed:', e);
                        });
                    }
                } catch(e) {}
            }

            // Conversión Base64 URL safe a Uint8Array para VAPID
            function urlBase64ToUint8Array(base64String) {
                var padding = '='.repeat((4 - base64String.length % 4) % 4);
                var base64 = (base64String + padding).replace(/\-/g, '+').replace(/_/g, '/');
                var rawData = window.atob(base64);
                var outputArray = new Uint8Array(rawData.length);
                for (var i = 0; i < rawData.length; ++i) {
                    outputArray[i] = rawData.charCodeAt(i);
                }
                return outputArray;
            }

            // Disparador de notificación nativa compatible con celulares (Android Chrome / iOS PWA / Escritorio)
            function triggerNativePhoneNotification(title, message, targetUrl) {
                if (!("Notification" in window) || Notification.permission !== "granted") {
                    return;
                }
                var appBaseUrl = '<?php echo (defined('APP_URL') ? rtrim((string)APP_URL, '/') : ''); ?>';
                var scpBase = appBaseUrl;
                if (scpBase.indexOf('/upload') === -1) {
                    scpBase += '/upload';
                }
                var cleanTarget = targetUrl.replace(/^\//, '');
                var fullTargetUrl = targetUrl.indexOf('http') === 0 ? targetUrl : (scpBase + '/scp/' + cleanTarget);
                var options = {
                    body: message || 'Nueva notificación',
                    icon: appBaseUrl + '/publico/img/pwa/icon-192.png',
                    badge: appBaseUrl + '/publico/img/pwa/icon-192.png',
                    vibrate: [200, 100, 200],
                    data: { url: fullTargetUrl }
                };

                // En Android Chrome ES OBLIGATORIO usar ServiceWorkerRegistration.showNotification
                if ('serviceWorker' in navigator) {
                    navigator.serviceWorker.ready.then(function(reg) {
                        return reg.showNotification("Tickets - " + title, options);
                    }).catch(function() {
                        try {
                            var nDesk = new Notification("Tickets - " + title, options);
                            nDesk.onclick = function() { window.focus(); window.location.href = fullTargetUrl; };
                        } catch(e) {}
                    });
                } else {
                    try {
                        var nDesk = new Notification("Tickets - " + title, options);
                        nDesk.onclick = function() { window.focus(); window.location.href = fullTargetUrl; };
                    } catch(e) {}
                }
            }

            // Configurar suscripción Web Push en el celular o PC
            function setupWebPushSubscription() {
                if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
                    return;
                }
                if (Notification.permission !== 'granted') {
                    return;
                }

                navigator.serviceWorker.ready.then(function(reg) {
                    return fetch('push_subscribe.php')
                        .then(function(r) { return (r && r.ok) ? r.json() : null; })
                        .catch(function() { return null; })
                        .then(function(data) {
                            if (!data || !data.vapid_public_key) return;
                            var convertedKey = urlBase64ToUint8Array(data.vapid_public_key);

                            return reg.pushManager.getSubscription().then(function(existingSub) {
                                if (existingSub) {
                                    return sendSubscriptionToServer(existingSub);
                                }
                                return reg.pushManager.subscribe({
                                    userVisibleOnly: true,
                                    applicationServerKey: convertedKey
                                }).then(function(newSub) {
                                    return sendSubscriptionToServer(newSub);
                                });
                            });
                        });
                }).catch(function() {});
            }

            function sendSubscriptionToServer(subscription) {
                try {
                    var subJson = subscription.toJSON();
                    return fetch('push_subscribe.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({
                            action: 'subscribe',
                            subscription: subJson
                        })
                    }).catch(function() {});
                } catch(e) {}
            }

            // Gestionar banner y permisos de notificación
            var pushBanner = document.getElementById('scpPushBannerLi');
            var pushBtn = document.getElementById('scpEnablePushBtn');

            function updatePushBannerState() {
                if (!("Notification" in window)) return;
                if (Notification.permission === 'default' && pushBanner) {
                    pushBanner.style.display = 'block';
                } else if (pushBanner) {
                    pushBanner.style.display = 'none';
                }
            }
            updatePushBannerState();

            if (pushBtn) {
                pushBtn.addEventListener('click', function(ev) {
                    ev.stopPropagation();
                    if (!("Notification" in window)) return;
                    Notification.requestPermission().then(function(perm) {
                        if (perm === 'granted') {
                            pushBtn.textContent = '✓ Activadas';
                            pushBtn.disabled = true;
                            setupWebPushSubscription();
                            setTimeout(function() { if (pushBanner) pushBanner.style.display = 'none'; }, 2000);
                        } else {
                            if (pushBanner) pushBanner.style.display = 'none';
                        }
                    });
                });
            }

            // Si ya tiene permiso concedido, sincronizar Web Push en segundo plano
            if ("Notification" in window && Notification.permission === "granted") {
                setupWebPushSubscription();
            } else if ("Notification" in window && Notification.permission === "default") {
                document.addEventListener('click', function() {
                    Notification.requestPermission().then(function(perm) {
                        updatePushBannerState();
                        if (perm === "granted") {
                            setupWebPushSubscription();
                        }
                    });
                }, { once: true });
            }

            // SSE (Server-Sent Events) para notificaciones en tiempo real
            var evtSource = null;
            function initNotificationSSE() {
                if (!window.EventSource) {
                    console.warn('EventSource no soportado en este navegador. Usando fallback de polling.');
                    window.setInterval(pollNotificationsFallback, 15000);
                    return;
                }

                if (evtSource) {
                    try { evtSource.close(); } catch(e) {}
                }

                var sseUrl = 'notifications_sse.php?last_id=' + lastNotifId;
                evtSource = new EventSource(sseUrl);

                evtSource.onmessage = function(e) {
                    try {
                        var data = JSON.parse(e.data);
                        if (!data.ok) return;

                        if (data.notifications && data.notifications.length > 0) {
                            var firstShown = false;
                            data.notifications.forEach(function(n) {
                                if (!firstShown) {
                                    showNotificationToast(n);
                                    firstShown = true;
                                }
                                addNotificationToDropdown(n);
                                if (n.id > lastNotifId) lastNotifId = n.id;
                            });
                            playNotificationSound();
                        }

                        updateBellBadge(data.total_unread);
                        if (data.last_id && data.last_id > lastNotifId) {
                            lastNotifId = data.last_id;
                        }
                    } catch (err) {
                        console.error('Error procesando evento SSE:', err);
                    }
                };

                evtSource.onerror = function() {
                    // El navegador reconecta automáticamente según la directiva retry
                };
            }

            // Fallback de polling en caso de navegadores antiguos sin EventSource
            var _pollRunning = false;
            function pollNotificationsFallback() {
                if (_pollRunning) return;
                _pollRunning = true;
                var url = 'notifications_poll.php?last_id=' + lastNotifId + '&_t=' + Date.now();
                fetch(url)
                    .then(function(r){ return r.json(); })
                    .then(function(data){
                        if (data.ok) {
                            if (data.notifications && data.notifications.length > 0) {
                                var firstShown = false;
                                data.notifications.forEach(function(n) {
                                    if (!firstShown) {
                                        showNotificationToast(n);
                                        firstShown = true;
                                    }
                                    addNotificationToDropdown(n);
                                    if (n.id > lastNotifId) lastNotifId = n.id;
                                });
                                playNotificationSound();
                            }
                            updateBellBadge(data.total_unread);
                        }
                    })
                    .catch(function(e){ console.error('Error en fallback de notificaciones:', e); })
                    .finally(function(){ _pollRunning = false; });
            }

            window.addEventListener('beforeunload', function() {
                if (evtSource) {
                    try { evtSource.close(); } catch(e) {}
                }
            });

            if (<?php echo isset($_SESSION['staff_id']) ? 'true' : 'false'; ?>) {
                initNotificationSSE();
            }
        });
    </script>
    <?php if ($hasEnCamino): ?>
    <script>
    (function() {
        var lastUpdate = 0;
        function sendLocation(pos) {
            var now = Date.now();
            if (now - lastUpdate < 10000) return; // Evitar spam, max cada 10s
            lastUpdate = now;

            var fd = new FormData();
            fd.append('lat', pos.coords.latitude);
            fd.append('lng', pos.coords.longitude);
            fd.append('csrf_token', '<?php echo $_SESSION['csrf_token'] ?? ''; ?>');
            
            fetch('ajax_location.php?action=update', {
                method: 'POST',
                body: fd
            }).then(r => r.json()).then(data => {
                if (data.ok) console.log('Ubicación actualizada');
            }).catch(e => console.error('Error enviando ubicación:', e));
        }

        if ("geolocation" in navigator) {
            navigator.geolocation.watchPosition(sendLocation, function(e) {
                console.warn('Error en geolocalización:', e.message);
            }, {
                enableHighAccuracy: true,
                maximumAge: 30000,
                timeout: 27000
            });
        }
    })();
    </script>
    <?php endif; ?>
    <?php $swPath = rtrim((string)parse_url(defined('APP_URL') ? APP_URL : '', PHP_URL_PATH), '/') . '/upload/sw.js'; ?>
    <script>
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register('<?php echo $swPath; ?>').catch(function(err) {
            console.warn('SW registration failed:', err);
        });
    }
    </script>
    <?php @include __DIR__ . '/../../partials/christmas-theme.inc.php'; ?>
</body>
</html>

