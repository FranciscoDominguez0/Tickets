# Sistema de Tickets

Helpdesk multi-tenant (multi-empresa) en PHP 8 procedural + MySQL, con Bootstrap 5,
jQuery, Summernote y Dompdf/PhpSpreadsheet vía Composer. No usa framework.

Para el mapa de módulos, convenciones de código y variables globales disponibles en
cada módulo, consulta [`AGENTS.md`](AGENTS.md).

## Requisitos

- PHP 8.2 con `mysqli`, `gd`, `zip`, `curl`, `openssl`
- MySQL 8.0 / MariaDB
- Composer
- Apache con `mod_rewrite` (o el contenedor Docker incluido)

## Configuración

La configuración se toma de variables de entorno. Copia el ejemplo y completa los valores:

```bash
cp .env.example .env
```

| Variable | Descripción |
|----------|-------------|
| `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASS`, `DB_NAME` | Conexión MySQL |
| `APP_NAME` | Nombre mostrado en la interfaz |
| `SECRET_KEY` | Clave para tokens HMAC y firmas (32–64 caracteres aleatorios) |
| `RESEND_API_KEY`, `RESEND_FROM` | Envío de correo vía API de Resend |
| `SMTP_*`, `MAIL_FROM*` | SMTP de emergencia |
| `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`, `VAPID_SUBJECT` | Web Push (PWA) |
| `RESTORE_PANEL_TOKEN` | Token del panel de restauración de backups (opcional) |
| `ERROR_NOTIFY_EMAIL` | Email que recibe alertas de errores críticos |

`.env` está ignorado por Git. Nunca subas secretos al repositorio.

## Estructura

```
config.php              Configuración, sesión, autoload y error handler
index.php               Redirige al login o al portal correspondiente
includes/               Auth, Database, helpers, Mailer, Logger, ErrorHandler
upload/                 Portal actual (cliente y agente)
  tickets.php           Portal del cliente
  scp/                  Panel del agente (router en scp/index.php)
publico/                CSS, imágenes y audio públicos
firmas/                 Firmas de usuarios (escritura)
storage/logs/           Logs del sistema (escritura)
scripts/                Tareas de mantenimiento (ej. billing_daily.php)
vendor/                 Dependencias de Composer (ignorado por Git)
```

Portales legado `cliente/` y `agente/` conviven con `upload/`, pero el desarrollo
se hace en `upload/`.

## Ejecución local

Con Apache apuntando a la raíz del proyecto:

```
http://localhost/sistema-tickets/
```

O con Docker:

```bash
docker compose up -d --build
```

El `compose.yaml` monta el código en solo lectura y deja escribibles únicamente
adjuntos, logos, firmas y logs. La base de datos no se expone fuera de localhost.

## Verificación

No hay suite de pruebas todavía. Lo disponible:

```bash
php scripts/lint.php            # php -l sobre todos los .php (sin vendor/)
composer validate --no-check-publish
```

El workflow `.github/workflows/php-lint.yml` ejecuta el lint en cada push/PR.
Para probar la aplicación manualmente:

- Portal cliente: `upload/tickets.php`
- Panel agente: `upload/scp/tickets.php`
- Filtros: `?filter=open|closed|mine|unassigned`
- AJAX: `?action=user_search&q=test`, `?action=ticket_preview&id=X`

## Seguridad

- Contraseñas con bcrypt (cost 10), CSRF en formularios, rate-limit de login y
  fingerprint de sesión (`includes/Auth.php`).
- Salida escapada con `html()`; usa prepared statements para SQL.
- Cabeceras CSP/HSTS/X-Frame-Options y bloqueo de directorios internos en `.htaccess`.
- Los directorios de subida tienen PHP deshabilitado (`tickets-security.conf`).
- Mantén `APP_DEBUG` en `false` en producción.
