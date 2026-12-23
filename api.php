<?php
// Аккаунты САРА. База лежит в sara_private и закрыта через .htaccess.
$dir = __DIR__ . '/sara_private';
if (!is_dir($dir)) mkdir($dir, 0700, true);
if (!is_file("$dir/.htaccess")) file_put_contents("$dir/.htaccess", "Require all denied\n");
ini_set('session.gc_maxlifetime', '2592000');
ini_set('session.use_strict_mode', '1');
mkdir_once("$dir/sessions"); session_save_path("$dir/sessions");
function mkdir_once($d) { if (!is_dir($d)) mkdir($d, 0700); }
session_set_cookie_params(['lifetime' => 2592000, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function out($data, $code = 200) { http_response_code($code); echo json_encode($data, JSON_UNESCAPED_UNICODE); exit; }
function fail($msg, $code = 400) { out(['error' => $msg], $code); }

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) fail('Неверный запрос');
$in = json_decode(file_get_contents('php://input'), true) ?: [];
$str = fn($k) => is_string($in[$k] ?? null) ? trim($in[$k]) : '';

$db = new PDO("sqlite:$dir/sara.sqlite");
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('CREATE TABLE IF NOT EXISTS users(id INTEGER PRIMARY KEY, phone TEXT UNIQUE, name TEXT, pass TEXT, bonus INTEGER DEFAULT 0, fails INTEGER DEFAULT 0, locked INTEGER DEFAULT 0, consent_at TEXT)');
$db->exec('CREATE TABLE IF NOT EXISTS orders(id INTEGER PRIMARY KEY, user_id INTEGER, text TEXT)');
function q($sql, $args = []) { global $db; $s = $db->prepare($sql); $s->execute($args); return $s; }

function profile($id) {
    $u = q('SELECT name, phone, bonus FROM users WHERE id=?', [$id])->fetch(PDO::FETCH_ASSOC);
    if (!$u) return null;
    $h = q('SELECT text FROM orders WHERE user_id=? ORDER BY id DESC LIMIT 20', [$id])->fetchAll(PDO::FETCH_COLUMN);
    return ['n' => $u['name'], 't' => $u['phone'], 'bonus' => (int)$u['bonus'], 'h' => array_map('htmlspecialchars', $h)];
}
function enter($id) { session_regenerate_id(true); $_SESSION['id'] = $id; out(['user' => profile($id)]); }

$a = $str('action');
$id = $_SESSION['id'] ?? null;
$phone = substr(preg_replace('/\D/', '', $str('phone')), -10);
$pass = is_string($in['pass'] ?? null) ? $in['pass'] : '';

$db->exec('CREATE TABLE IF NOT EXISTS kv(k TEXT PRIMARY KEY, v TEXT)');
function get($k) { return q('SELECT v FROM kv WHERE k=?', [$k])->fetchColumn(); }
function put($k, $v) { q('REPLACE INTO kv(k,v) VALUES(?,?)', [$k, $v]); }
$DEF = json_decode(<<<'JSON'
{"menu": [{"name": "Круассан с карамелью", "price": 320, "kind": "cr", "zaton": 0, "hidden": 0, "img": "img/1.jpg"}, {"name": "Капучино", "price": 240, "kind": "co", "zaton": 0, "hidden": 0, "img": "img/2.jpg"}, {"name": "Ролл Цезарь горячий", "price": 250, "kind": "", "zaton": 0, "hidden": 0, "img": "img/3.jpg"}, {"name": "Ролл Цезарь запечённый", "price": 250, "kind": "", "zaton": 0, "hidden": 0, "img": "img/4.jpg"}, {"name": "Пицца Маргарита", "price": 500, "kind": "pz", "zaton": 1, "hidden": 0, "img": "img/5.jpg"}, {"name": "Шаурма классическая", "price": 350, "kind": "", "zaton": 0, "hidden": 0, "img": "img/6.jpg"}, {"name": "Фетучини с курицей и грибами", "price": 440, "kind": "", "zaton": 0, "hidden": 0, "img": "img/7.jpg"}], "promos": [{"title": "При покупке круассана — кофе в подарок!", "text": "Акция действует во всех филиалах.", "zaton": 0, "img": "img/a1.jpg"}, {"title": "При заказе 5 пицц — шестая пицца «Маргарита» в подарок!", "text": "Акция действует при покупке абсолютно любых пицц.", "zaton": 1, "img": "img/a2.jpg"}, {"title": "Роллы «Цезарь» с курицей по 250 ₽", "text": "Горячие и запечённые. Во всех филиалах.", "zaton": 0, "img": "img/a3.jpg"}], "phones": ["+79963068092", "+79397488888", "+79033219653"], "links": {"Telegram": "", "MAX": "", "Instagram": "https://www.instagram.com/sara__bistro", "WhatsApp": "https://wa.me/79033219653"}, "requisites": "ИП [ФИО] · ИНН [номер] · ОГРНИП [номер] · [email]", "about": "Дорогие гости!\n\nСАРА — это наша маленькая семейная история, созданная с большой любовью. Мы назвали наше заведение в честь любимой дочери, вложив в него частичку самого дорогого для нас.\n\nНам хочется, чтобы, переступая порог САРЫ, вы чувствовали себя не просто гостями, а желанными друзьями. Чтобы здесь было уютно за чашкой кофе, вкусно за семейным обедом и тепло в каждой встрече.\n\nМы верим, что самые счастливые моменты складываются из простых вещей: вкусной еды, искренних улыбок и людей, с которыми хочется разделить этот момент.\n\nСпасибо, что выбираете нас и становитесь частью нашей истории!\n\nС теплом и любовью, ваша САРА. 🤎"}
JSON, true);
$content = json_decode(get('content') ?: 'null', true);
if ($a === 'content') { if ($content) array_walk_recursive($content, function (&$v) { if (is_string($v)) $v = htmlspecialchars($v); }); out(['content' => $content]); }
if ($a === 'admin_login') {
    if ((int)get('locked') > time()) fail('Слишком много попыток. Подождите 15 минут.', 429);
    if (!password_verify($pass, get('admin') ?: '$2y$10$.Mj.MpXE9CNzL55UUKLkNesM.cH3jxl2OAAb.1ujkttXdvKD3R4d6')) {
        $n = (int)get('fails') + 1; put('fails', $n % 5); if ($n >= 5) put('locked', time() + 900);
        fail('Неверный пароль', 401);
    }
    session_regenerate_id(true); $_SESSION['admin'] = 1; put('fails', 0); out(['ok' => 1]);
}
if (strpos($a, 'admin_') === 0) {
    if (empty($_SESSION['admin'])) fail('Войдите как администратор', 401);
    if ($a === 'admin_get') out(['content' => $content ?: $DEF, 'orders' => q('SELECT u.name, u.phone, o.text FROM orders o JOIN users u ON u.id=o.user_id ORDER BY o.id DESC LIMIT 100')->fetchAll(PDO::FETCH_ASSOC)]);
    if ($a === 'admin_save') {
        $c = $in['content'] ?? null;
        if (!is_array($c) || empty($c['menu'])) fail('Пустые данные');
        foreach ($c['links'] as $u) if ($u !== '' && strpos($u, 'https://') !== 0) fail('Ссылки должны начинаться с https://');
        foreach ($c['menu'] as &$m) $m['price'] = max(0, (int)$m['price']);
        put('content', json_encode($c, JSON_UNESCAPED_UNICODE)); out(['ok' => 1]);
    }
    if ($a === 'admin_upload') {
        $bin = base64_decode($str('data'), true);
        $info = $bin ? @getimagesizefromstring($bin) : false;
        if (!$info || $info[2] !== IMAGETYPE_JPEG || strlen($bin) > 2000000) fail('Нужно фото JPEG до 2 МБ');
        if (!is_dir(__DIR__ . '/img')) mkdir(__DIR__ . '/img', 0755);
        $f = 'img/' . bin2hex(random_bytes(8)) . '.jpg'; file_put_contents(__DIR__ . "/$f", $bin); out(['path' => $f]);
    }
    if ($a === 'admin_pass') { if (strlen($pass) < 10) fail('Пароль: от 10 символов'); put('admin', password_hash($pass, PASSWORD_DEFAULT)); out(['ok' => 1]); }
}
if ($a === 'me') out(['user' => $id ? profile($id) : null]);
if ($a === 'register') {
    $name = mb_substr($str('name'), 0, 60);
    if ($name === '' || strlen($phone) !== 10) fail('Проверьте имя и номер телефона');
    if (strlen($pass) < 8 || strlen($pass) > 72) fail('Пароль: от 8 символов');
    if (empty($in['consent'])) fail('Нужно согласие на обработку данных');
    if (q('SELECT 1 FROM users WHERE phone=?', [$phone])->fetch()) fail('Этот номер уже зарегистрирован. Войдите.');
    q('INSERT INTO users(phone,name,pass,consent_at) VALUES(?,?,?,?)', [$phone, $name, password_hash($pass, PASSWORD_DEFAULT), date('c')]);
    enter($db->lastInsertId());
}
if ($a === 'login') {
    $u = q('SELECT * FROM users WHERE phone=?', [$phone])->fetch(PDO::FETCH_ASSOC);
    if ($u && $u['locked'] > time()) fail('Слишком много попыток. Подождите 15 минут.', 429);
    if (!$u || !password_verify($pass, $u['pass'])) {
        if ($u) q('UPDATE users SET fails=CASE WHEN fails>=4 THEN 0 ELSE fails+1 END, locked=CASE WHEN fails>=4 THEN ? ELSE 0 END WHERE id=?', [time() + 900, $u['id']]);
        fail('Неверный телефон или пароль', 401);
    }
    q('UPDATE users SET fails=0, locked=0 WHERE id=?', [$u['id']]);
    enter($u['id']);
}
if ($a === 'logout') { $_SESSION = []; session_destroy(); out(['ok' => 1]); }
if (!$id) fail('Войдите в аккаунт', 401);
if ($a === 'order') { q('INSERT INTO orders(user_id,text) VALUES(?,?)', [$id, mb_substr($str('text'), 0, 1000)]); out(['ok' => 1]); }
if ($a === 'delete') {
    q('DELETE FROM orders WHERE user_id=?', [$id]); q('DELETE FROM users WHERE id=?', [$id]);
    $_SESSION = []; session_destroy(); out(['ok' => 1]);
}
fail('Неизвестное действие');
