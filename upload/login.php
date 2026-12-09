<?php
/**
 * LOGIN CLIENTE
 * Formulario de autenticación para usuarios
 * 
 * SQL: SELECT id, email, firstname, lastname, password FROM users WHERE email = ? AND status = "active"
 */

require_once '../config.php';
require_once '../includes/helpers.php';

// Generar CSRF token si no existe
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$helpdeskStatus = (string)getAppSetting('system.helpdesk_status', 'online');
$offlineNotice = '';
if ($helpdeskStatus === 'offline' || (string)($_GET['msg'] ?? '') === 'offline') {
    $offlineNotice = 'Sistema en mantenimiento.';
}

$loginMsg = (string)($_GET['msg'] ?? '');
if ($loginMsg === 'timeout') {
    $_SESSION['flash_error'] = 'Tu sesión expiró por inactividad. Inicia sesión nuevamente.';
}

// Si ya está logueado, redirigir
if (isset($_SESSION['user_id'])) {
    header('Location: tickets.php');
    exit;
}

$error = '';
$success = '';
$prefillEmail = '';

if (isset($_SESSION['flash_error']) || isset($_SESSION['flash_success']) || isset($_SESSION['flash_email'])) {
    $error = (string)($_SESSION['flash_error'] ?? '');
    $success = (string)($_SESSION['flash_success'] ?? '');
    $prefillEmail = (string)($_SESSION['flash_email'] ?? '');
    unset($_SESSION['flash_error'], $_SESSION['flash_success'], $_SESSION['flash_email']);
}

$supportEmail = (string)getAppSetting('mail.admin_notify_email', defined('ADMIN_NOTIFY_EMAIL') ? (string)ADMIN_NOTIFY_EMAIL : 'cuenta9fran@gmail.com');

if ($_POST) {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $prefillEmail = $email;

    if ($helpdeskStatus === 'offline') {
        $_SESSION['flash_email'] = $prefillEmail;
        header('Location: login.php?msg=offline');
        exit;
    }

    if (!Auth::validateCSRF($_POST['csrf_token'] ?? '')) {
        $_SESSION['flash_error'] = 'Token de seguridad inválido';
        $_SESSION['flash_email'] = $prefillEmail;
        header('Location: login.php');
        exit;
    }

    if (empty($email) || empty($password)) {
        $_SESSION['flash_error'] = 'Email y contraseña son requeridos';
        $_SESSION['flash_email'] = $prefillEmail;
        header('Location: login.php');
        exit;
    }

        $user = Auth::loginUser($email, $password);
        if ($user) {
            $_SESSION['user_login_time'] = time();
            $_SESSION['user_last_activity'] = time();
            $_SESSION['user_login_ip'] = getUserIpAddress();
            
            $return = trim((string)($_GET['return'] ?? ''));
            if ($return !== '' && strpos($return, 'login.php') === false && strpos($return, 'logout.php') === false) {
                header('Location: ' . $return);
            } else {
                header('Location: tickets.php');
            }
            exit;
        }

        $_SESSION['flash_error'] = (string)(Auth::$lastError ?: 'Email o contraseña incorrectos');
        $_SESSION['flash_email'] = $prefillEmail;
        header('Location: login.php');
        exit;
}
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
                var pathParts = a.pathname.split('/');
                pathParts[pathParts.length - 1] = 'tickets.php';
                return pathParts.join('/') + '#';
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
            var isGeneric = window.location.pathname.indexOf(genericPage) !== -1 && !window.location.search;
            
            var savedUrl = null;
            try { savedUrl = sessionStorage.getItem('clientCurrentUrl'); } catch(e) {}
            
            if (isGeneric && savedUrl && savedUrl !== currentActualUrl) {
                var isReload = false;
                if (window.performance && window.performance.navigation) {
                    isReload = window.performance.navigation.type === 1;
                }
                if (isReload) {
                    window.location.replace(savedUrl);
                }
            } else {
                try { sessionStorage.setItem('clientCurrentUrl', currentActualUrl); } catch(e) {}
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
    <title>Login - <?php echo APP_NAME; ?></title>
    <?php
    echo renderOpenGraphTags([
        'title'       => 'Acceso a Clientes - ' . APP_NAME,
        'description' => 'Inicia sesión en tu cuenta para gestionar y consultar tus tickets de soporte técnico.',
    ]);
    ?>
    <?php $loginCssV = (int)(@filemtime(__DIR__ . '/../publico/css/login.css') ?: 1); ?>
    <link rel="stylesheet" href="scp/css/vendor/bootstrap-icons-1.11.1.css">
    <link rel="stylesheet" href="../publico/css/login.css?v=<?php echo $loginCssV; ?>">
</head>
<?php
$brandLogo = (string)getCompanyLogoUrl('publico/img/vigitec-logo.webp');
$bgMode = (string)getAppSetting('login.background_mode', 'default');
$loginBg = $bgMode === 'custom' ? (string)getBrandAssetUrl('login.background', '') : '';
$bodyStyle = $loginBg !== ''
    ? ('background-color: #f6f7fb; background-image: linear-gradient(135deg, rgba(240, 244, 248, 0.92) 0%, rgba(226, 232, 240, 0.92) 100%), url(' . html($loginBg) . '); background-size: cover, cover; background-position: center, center; background-repeat: no-repeat, no-repeat;')
    : '';

// Dark Mode logic for Login (Cookie based since user is not logged in)
$isPortalDarkModeEnabled = (string)getAppSetting('portal.dark_mode_enabled', '1') === '1';
// If enabled, default to dark unless cookie explicitly says '0'
if ($isPortalDarkModeEnabled) {
    $isDarkMode = !isset($_COOKIE['client_dark_mode']) || $_COOKIE['client_dark_mode'] === '1';
} else {
    $isDarkMode = false;
}
?>
<body style="<?php echo $bodyStyle; ?>" class="<?php echo $isDarkMode ? 'dark-mode' : ''; ?>">
    <link rel="stylesheet" href="css/client_dark.css?v=<?php echo (int)@filemtime(__DIR__ . '/css/client_dark.css'); ?>">
    <div class="support-center-wrapper">
        <!-- HEADER SUPERIOR -->
        <div class="support-header">
            <div class="support-header-left">
                <img src="<?php echo html($brandLogo); ?>" alt="VIGITEC PANAMA" class="vigitec-logo">
            </div>
            <div class="support-header-right d-flex align-items-center gap-3">
                <?php if ($isPortalDarkModeEnabled): ?>
                <button type="button" id="loginDarkModeBtn" class="btn btn-outline-secondary btn-sm" style="border-radius:999px; width:34px; height:34px; padding:0; display:inline-flex; align-items:center; justify-content:center; border-color: rgba(0,0,0,0.1);" title="Alternar modo oscuro">
                    <i class="bi <?php echo $isDarkMode ? 'bi-sun' : 'bi-moon-stars'; ?>" style="font-size:16px;"></i>
                </button>
                <?php endif; ?>
                <a href="#" class="header-login-link">Acceder</a>
            </div>
        </div>

        <!-- NAVEGACIÓN -->
        <div class="support-nav">
            <button class="nav-item active">Centro de soporte</button>
        </div>

        <!-- CONTENIDO PRINCIPAL -->
        <div class="support-content">
            <div class="welcome-section">
                <h2 class="welcome-title">Iniciar sesión en <?php echo APP_NAME; ?></h2>
                <p class="welcome-text">Para servirle mejor, recomendamos a nuestros clientes registrarse para una cuenta.</p>
            </div>

            <!-- PANEL DE LOGIN -->
            <div class="login-panel login-panel-split">
                <!-- COLUMNA IZQUIERDA - FORMULARIO -->
                <div class="login-panel-left">
                    <div class="login-form-header">
                        <h2 class="login-form-title">Inicia sesión</h2>
                        <p class="login-form-subtitle">Accede a tu cuenta para gestionar tus solicitudes.</p>
                    </div>
                    <form method="post" class="login-form">
                        <!-- Alertas -->
                        <?php if ($offlineNotice): ?>
                            <div class="alert alert-warning" data-alert-static="1"><?php echo html($offlineNotice); ?></div>
                        <?php endif; ?>
                        <?php if ($error): ?>
                            <div class="alert alert-danger"><?php echo html($error); ?></div>
                        <?php endif; ?>

                        <?php if ($success): ?>
                            <div class="alert alert-success"><?php echo html($success); ?></div>
                        <?php endif; ?>

                        <!-- Email -->
                        <div class="form-group">
                            <label for="email">Correo electrónico</label>
                            <input 
                                type="email" 
                                id="email" 
                                name="email" 
                                placeholder="Correo electrónico"
                                value="<?php echo htmlspecialchars($prefillEmail); ?>"
                                required
                            >
                        </div>

                        <!-- Contraseña -->
                        <div class="form-group">
                            <label for="password">Contraseña</label>
                            <div style="position: relative;">
                                <input 
                                    type="password" 
                                    id="password" 
                                    name="password" 
                                    autocomplete="current-password"
                                    placeholder="Contraseña"
                                    required
                                    style="padding-right: 40px; width: 100%; box-sizing: border-box;"
                                >
                                <button type="button" id="togglePasswordUser" tabindex="-1" style="position: absolute; right: 12px; top: 50%; transform: translateY(-50%); background: none; border: none; cursor: pointer; color: #64748b; padding: 0; display: flex; align-items: center; justify-content: center;">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                        <circle cx="12" cy="12" r="3"></circle>
                                    </svg>
                                </button>
                            </div>
                        </div>

                        <div class="login-forgot">
                            <a href="forgot.php" class="register-link">Olvidé mi contraseña</a>
                        </div>

                        <!-- CSRF Token -->
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

                        <!-- Botón Login -->
                        <button type="submit" class="btn-login">Inicia Sesión</button>

                        <div class="login-side-links">
                            <p class="register-text">
                                ¿Sin cuenta?
                                <a href="registrar.php" class="register-link">Crear cuenta</a>
                            </p>
                            <p class="agent-text">
                                ¿Eres agente?
                                <a href="scp/login.php" class="agent-link">Entrar</a>
                            </p>
                        </div>
                    </form>
                </div>

                <!-- COLUMNA DERECHA - ENLACES E ICONO -->
                <div class="login-panel-right login-panel-right-center">
                    <div class="login-corner-mark" aria-hidden="true">
                        <span class="login-corner-dot"></span>
                        <span class="login-corner-text">
                            <span class="login-corner-text-top">SISTEMA</span>
                            <span class="login-corner-text-bottom">TICKETS</span>
                        </span>
                    </div>
                    <div class="login-welcome">
                        <h2 class="login-welcome-title">Hola, <span>¡bienvenido!</span></h2>
                        <p class="login-welcome-text">Inicia sesión para crear y dar seguimiento a tus solicitudes. Estamos aquí para ayudarte.</p>
                    </div>
                    <div class="lock-icon">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M8 11V8.6C8 6.1 9.9 4.2 12.4 4.2c2.5 0 4.4 1.9 4.4 4.4V11" />
                            <path d="M7.2 11h9.6c1 0 1.9.8 1.9 1.9v5.1c0 1-.8 1.9-1.9 1.9H7.2c-1 0-1.9-.8-1.9-1.9v-5.1c0-1 .8-1.9 1.9-1.9Z" />
                            <path d="M12 14.1v2.8" />
                            <path d="M10.9 14.1a1.1 1.1 0 1 0 2.2 0a1.1 1.1 0 0 0-2.2 0Z" />
                        </svg>
                    </div>
                </div>
            </div>

        </div>

        <!-- FOOTER -->
        <div class="support-footer">
            <p class="copyright">
                Derechos de autor &copy; <?php echo date('Y'); ?> <?php echo htmlspecialchars(getAppSetting('company.name', 'Vigitec Panama')); ?> - <?php echo APP_NAME; ?> - Todos los derechos reservados.
            </p>
        </div>
    </div>

    <script>
        // Prevenir submit duplicado
        document.querySelector('form').addEventListener('submit', function(e) {
            const btn = this.querySelector('.btn-login');
            if (btn.disabled) {
                e.preventDefault();
                return false;
            }
            btn.disabled = true;
            btn.classList.add('loading');
            btn.textContent = 'Verificando...';
        });

        // Auto-ocultar alertas
        (function () {
            try {
                var alerts = document.querySelectorAll('.login-form .alert:not([data-alert-static="1"])');
                if (!alerts || !alerts.length) return;
                setTimeout(function () {
                    try {
                        alerts.forEach(function (el) {
                            try {
                                el.style.transition = 'opacity 300ms ease';
                                el.style.opacity = '0';
                                setTimeout(function () {
                                    try { el.remove(); } catch (e2) { if (el && el.parentNode) el.parentNode.removeChild(el); }
                                }, 320);
                            } catch (e1) {}
                        });
                    } catch (e3) {}
                }, 4500);
            } catch (e4) {}
        })();
        // Mostrar/Ocultar contraseña
        var toggleUserBtn = document.getElementById('togglePasswordUser');
        var pwdUserInput = document.getElementById('password');
        if(toggleUserBtn && pwdUserInput) {
            toggleUserBtn.addEventListener('click', function() {
                var isPassword = pwdUserInput.getAttribute('type') === 'password';
                pwdUserInput.setAttribute('type', isPassword ? 'text' : 'password');
                if (isPassword) {
                    this.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path><line x1="1" y1="1" x2="23" y2="23"></line></svg>';
                } else {
                    this.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>';
                }
            });
        }
        // Dark Mode Toggle for Login
        var loginDarkBtn = document.getElementById('loginDarkModeBtn');
        if (loginDarkBtn) {
            loginDarkBtn.addEventListener('click', function() {
                var isDark = document.body.classList.contains('dark-mode');
                var nextDark = !isDark;
                
                if (nextDark) document.body.classList.add('dark-mode');
                else document.body.classList.remove('dark-mode');
                
                var icon = this.querySelector('i');
                if (icon) {
                    icon.classList.remove('bi-sun', 'bi-moon-stars');
                    icon.classList.add(nextDark ? 'bi-sun' : 'bi-moon-stars');
                }
                
                // Save in cookie (30 days)
                var d = new Date();
                d.setTime(d.getTime() + (30*24*60*60*1000));
                document.cookie = "client_dark_mode=" + (nextDark ? "1" : "0") + ";expires=" + d.toUTCString() + ";path=/";
            });
        }
    </script>
    <?php @include __DIR__ . '/partials/christmas-theme.inc.php'; ?>
</body>
</html>
