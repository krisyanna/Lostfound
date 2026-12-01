<?php
/* =====================================================
   Configuration: edit your database credentials here
   ===================================================== */
const DB_HOST = 'localhost';
const DB_NAME = 'lostfound';
const DB_USER = 'root';
const DB_PASS = '';

/* =====================================================
   Session and security headers
   ===================================================== */
session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Strict',
    'secure'   => !empty($_SERVER['HTTPS']),
]);
session_start();

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header(
    "Content-Security-Policy: default-src 'self'; "
    . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; "
    . "font-src https://fonts.gstatic.com; "
    . "img-src 'self' data:; "
    . "script-src 'self' 'unsafe-inline'"
);

/* =====================================================
   Helpers
   ===================================================== */

// Database connection (single shared PDO instance)
function db()
{
    static $pdo;

    return $pdo ??= new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
}

// Escape output for HTML
function e($s)
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

// CSRF token
function csrf()
{
    return $_SESSION['t'] ??= bin2hex(random_bytes(16));
}

function tok()
{
    return '<input type="hidden" name="t" value="' . csrf() . '">';
}

function chk()
{
    if (
        $_SERVER['REQUEST_METHOD'] === 'POST'
        && !hash_equals($_SESSION['t'] ?? '', $_POST['t'] ?? '')
    ) {
        http_response_code(400);
        die('Invalid request token.');
    }
}

// Current logged-in user (or null)
function me()
{
    return $_SESSION['u'] ?? null;
}

// Require login, and optionally a specific role
function need(...$roles)
{
    $u = me();

    if (!$u) {
        header('Location: login.php');
        exit;
    }

    if ($roles && !in_array($u['role'], $roles, true)) {
        http_response_code(403);
        die('Access denied.');
    }
}

// Write an entry to the activity log
function logit($action, $details = '')
{
    db()
        ->prepare('INSERT INTO activity_logs(user_id, action, details, ip) VALUES(?, ?, ?, ?)')
        ->execute([
            me()['id'] ?? null,
            $action,
            mb_substr($details, 0, 255),
            $_SERVER['REMOTE_ADDR'] ?? '',
        ]);
}

// Set or get a one-time flash message
function flash($m = null)
{
    if ($m !== null) {
        $_SESSION['f'] = $m;
        return;
    }

    $x = $_SESSION['f'] ?? '';
    unset($_SESSION['f']);

    return $x;
}

// Ticket number, e.g. LF-0001
function tno($id)
{
    return 'LF-' . str_pad($id, 4, '0', STR_PAD_LEFT);
}

// Strip tags, trim, and limit length
function clean($s, $max)
{
    return mb_substr(trim(strip_tags((string) $s)), 0, $max);
}

/* =====================================================
   Page layout
   ===================================================== */

function head($title, $print = false)
{
    $u   = me();
    $cur = basename($_SERVER['SCRIPT_NAME']);

    // Nav link helper: highlights the current page
    $n = fn($file, $label) =>
        '<a href="' . $file . '"' . ($cur === $file ? ' class="on"' : '') . '>' . $label . '</a>';

    echo '<!doctype html>'
        . '<html lang="en">'
        . '<head>'
        . '<meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . e($title) . ' · CvSU Lost &amp; Found</title>'
        . '<meta name="theme-color" content="#00693a">'
        . '<link rel="preconnect" href="https://fonts.googleapis.com">'
        . '<link href="https://fonts.googleapis.com/css2?family=Source+Sans+3:wght@400;600;700&family=Source+Serif+4:wght@600;700&display=swap" rel="stylesheet">'
        . '<link rel="stylesheet" href="style.css">'
        . '</head>'
        . '<body>';

    // White header
    echo '<header class="top">'
        . '<a class="brand" href="index.php">'
        . '<img src="logo.png" alt="Cavite State University seal" height="54">'
        . '<span>Lost &amp; Found<small>Cavite State University · Indang</small></span>'
        . '</a>';

    if ($u) {
        echo '<form method="post" action="logout.php" class="who">'
            . '<span>' . e($u['name']) . ' · ' . e($u['role']) . '</span>'
            . tok()
            . '<button class="btn ghost sm">Log out</button>'
            . '</form>';
    }

    echo '</header>';

    // Green navigation bar
    if ($u) {
        echo '<nav class="menu">' . $n('index.php', 'Browse');

        if ($u['role'] === 'student') {
            echo $n('report.php', 'Report an item')
                . $n('my.php', 'My activity');
        }

        if ($u['role'] === 'admin') {
            echo $n('admin.php', 'Admin');
        }

        echo '</nav>';
    }

    echo '<main>';

    if ($f = flash()) {
        echo '<div class="note">' . e($f) . '</div>';
    }
}

function foot()
{
    echo '</main>'
        . '<footer class="foot">© ' . date('Y') . ' Cavite State University · Lost and Found System</footer>'
        . '<script>
            // Confirm dialogs for [data-confirm] buttons
            document.querySelectorAll("[data-confirm]").forEach(b =>
                b.addEventListener("click", x => {
                    if (!confirm(b.dataset.confirm)) x.preventDefault();
                })
            );

            // Auto-submit forms when a [data-auto] select changes
            document.querySelectorAll("[data-auto]").forEach(s =>
                s.addEventListener("change", () => s.form.submit())
            );

            // Photo upload preview
            var p = document.getElementById("photo");
            if (p) {
                p.addEventListener("change", () => {
                    var f = p.files[0], i = document.getElementById("prev");
                    if (f) {
                        i.src = URL.createObjectURL(f);
                        i.hidden = false;
                    }
                });
            }
        </script>'
        . '</body></html>';
}

// Status badge, e.g. Lost / Found / Claimed
function badge($s)
{
    return '<span class="bd ' . e($s) . '">' . e($s) . '</span>';
}