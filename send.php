<?php
// Заявки и заказы с сайта CLAVIS уходят письмом на почту отдела продаж.
// Фронт шлёт JSON: {kind: "lead"|"order", subject, data: {...}}.
header('Content-Type: application/json; charset=utf-8');
const TO = 'order.clavis@yandex.ru';
const FROM = 'site@liquidclavis.com';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('{"ok":false}'); }
$raw = file_get_contents('php://input', false, null, 0, 20000);
$in = json_decode($raw, true);
if (!is_array($in) || !empty($in['data']['website'])) { http_response_code(400); exit('{"ok":false}'); } // website: ловушка для ботов

// не больше 10 писем с одного IP за 10 минут
$ip = preg_replace('/[^0-9a-f.:]/i', '', $_SERVER['REMOTE_ADDR'] ?? '');
$bucket = sys_get_temp_dir() . '/clavis_rl_' . md5($ip);
$hits = array_filter(explode(',', @file_get_contents($bucket) ?: ''), fn($t) => $t > time() - 600);
if (count($hits) >= 10) { http_response_code(429); exit('{"ok":false}'); }
$hits[] = time(); @file_put_contents($bucket, implode(',', $hits));

$clean = fn($s) => trim(preg_replace('/[\r\n]+/', ' ', mb_substr((string)$s, 0, 500)));
$kind = $in['kind'] === 'order' ? 'Заказ' : 'Заявка';
$subject = $clean($in['subject'] ?? '') ?: $kind;
$lines = [];
foreach (($in['data'] ?? []) as $k => $v) {
  if (is_array($v)) $v = json_encode($v, JSON_UNESCAPED_UNICODE);
  $lines[] = $clean($k) . ': ' . mb_substr((string)$v, 0, 2000);
}
$lines[] = '';
$lines[] = 'Страница: ' . $clean($_SERVER['HTTP_REFERER'] ?? '');
$lines[] = 'Время: ' . date('d.m.Y H:i');

$headers = implode("\r\n", [
  'From: CLAVIS сайт <' . FROM . '>',
  'Reply-To: ' . (filter_var($in['data']['email'] ?? '', FILTER_VALIDATE_EMAIL) ?: FROM),
  'MIME-Version: 1.0',
  'Content-Type: text/plain; charset=utf-8',
  'Content-Transfer-Encoding: 8bit',
]);
$ok = mail(TO, '=?UTF-8?B?' . base64_encode("$kind с сайта: $subject") . '?=', implode("\n", $lines), $headers, '-f' . FROM);
echo json_encode(['ok' => $ok]);
