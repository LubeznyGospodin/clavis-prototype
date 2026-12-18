<?php
// Заявки и заказы с сайта CLAVIS уходят письмом на почту отдела продаж.
// Фронт шлёт JSON: {kind: "lead"|"order", subject, data: {...}}. Код совместим со старым PHP 5.4+.
header('Content-Type: application/json; charset=utf-8');
define('TO', 'order.clavis@yandex.ru');
define('FROM', 'site@liquidclavis.com');

function clean($s) { $s = (string)$s; $s = function_exists('mb_substr') ? mb_substr($s, 0, 500, 'UTF-8') : substr($s, 0, 1500); return trim(preg_replace('/[\r\n]+/', ' ', $s)); }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('{"ok":false}'); }
$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in) || !empty($in['data']['website'])) { http_response_code(400); exit('{"ok":false}'); } // website: ловушка для ботов

// не больше 10 писем с одного IP за 10 минут
$ip = isset($_SERVER['REMOTE_ADDR']) ? preg_replace('/[^0-9a-f.:]/i', '', $_SERVER['REMOTE_ADDR']) : '';
$bucket = sys_get_temp_dir() . '/clavis_rl_' . md5($ip);
$hits = array();
foreach (explode(',', (string)@file_get_contents($bucket)) as $t) if ((int)$t > time() - 600) $hits[] = (int)$t;
if (count($hits) >= 10) { http_response_code(429); exit('{"ok":false}'); }
$hits[] = time(); @file_put_contents($bucket, implode(',', $hits));

$kind = (isset($in['kind']) && $in['kind'] === 'order') ? 'Заказ' : 'Заявка';
$subject = clean(isset($in['subject']) ? $in['subject'] : '');
if ($subject === '') $subject = $kind;
$data = (isset($in['data']) && is_array($in['data'])) ? $in['data'] : array();
$lines = array();
foreach ($data as $k => $v) {
  if (is_array($v)) $v = json_encode($v);
  $lines[] = clean($k) . ': ' . substr((string)$v, 0, 4000);
}
$lines[] = '';
$lines[] = 'Страница: ' . clean(isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '');
$lines[] = 'Время: ' . date('d.m.Y H:i');

$reply = (isset($data['email']) && filter_var($data['email'], FILTER_VALIDATE_EMAIL)) ? $data['email'] : FROM;
$headers = "From: =?UTF-8?B?" . base64_encode('CLAVIS сайт') . "?= <" . FROM . ">\r\nReply-To: " . $reply . "\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=utf-8\r\nContent-Transfer-Encoding: 8bit";
$ok = mail(TO, '=?UTF-8?B?' . base64_encode($kind . ' с сайта: ' . $subject) . '?=', implode("\n", $lines), $headers, '-f' . FROM);
echo json_encode(array('ok' => (bool)$ok));
