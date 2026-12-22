<?php
declare(strict_types=1);

function text_length(string $value): int {
    if (function_exists('mb_strlen')) return mb_strlen($value, 'UTF-8');
    return preg_match_all('/./us', $value, $matches) ?: 0;
}

function respond(int $status, array $payload): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function h(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, ['success' => false, 'message' => 'Метод не поддерживается.']);
}

session_name('liholetov_site');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

$token = (string)($_POST['csrf_token'] ?? '');
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
    respond(403, ['success' => false, 'message' => 'Сессия формы устарела. Обновите страницу.']);
}

// Ограничение частоты отправки в рамках сессии.
$now = time();
if (!empty($_SESSION['last_submit']) && ($now - (int)$_SESSION['last_submit']) < 30) {
    respond(429, ['success' => false, 'message' => 'Подождите немного перед следующей отправкой.']);
}

// Honeypot: поле должно оставаться пустым.
if (!empty($_POST['website'])) {
    respond(200, ['success' => true]);
}

$name = trim((string)($_POST['name'] ?? ''));
$email = trim((string)($_POST['email'] ?? ''));
$message = trim((string)($_POST['message'] ?? ''));
$personalConsent = isset($_POST['personal_consent']) && $_POST['personal_consent'] === 'on';
$policyAck = isset($_POST['policy_ack']) && $_POST['policy_ack'] === 'on';
$newsletterConsent = isset($_POST['newsletter_consent']) && $_POST['newsletter_consent'] === 'on';

if ($name === '' || text_length($name) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL) || text_length($email) > 190 || $message === '' || text_length($message) > 5000) {
    respond(422, ['success' => false, 'message' => 'Проверьте имя, электронную почту и текст сообщения.']);
}
if (!$personalConsent || !$policyAck) {
    respond(422, ['success' => false, 'message' => 'Для отправки необходимо подтвердить обязательные согласия.']);
}

$config = require __DIR__ . '/config.php';
$recipient = (string)($config['recipient'] ?? 'katerina9372@mail.ru');
if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
    respond(500, ['success' => false, 'message' => 'Не настроен адрес получателя.']);
}

$host = preg_replace('/[^a-zA-Z0-9.-]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
if ($host === '' || $host === 'localhost') $host = 'localhost';
$from = 'no-reply@' . $host;

$siteTitle = 'Александр Лихолетов';
$subjectText = (string)($config['subject_prefix'] ?? 'Новое обращение с сайта') . ': ' . $name;
$subject = '=?UTF-8?B?' . base64_encode($subjectText) . '?=';

$sentAt = date('d.m.Y H:i:s');
$nameHtml = h($name);
$emailHtml = h($email);
$messageHtml = nl2br(h($message));
$personalText = $personalConsent ? 'Да' : 'Нет';
$policyText = $policyAck ? 'Да' : 'Нет';
$newsletterText = $newsletterConsent ? 'Да' : 'Нет';

$html = '<!doctype html>
<html lang="ru">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"><title>Новое обращение</title></head>
<body style="margin:0;padding:30px 12px;background:#f3eee5;font-family:Arial,Helvetica,sans-serif;color:#292923;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:680px;margin:0 auto;background:#fffdf9;border:1px solid #e5dccf;">
<tr><td style="padding:30px 34px;background:#343a34;color:#f8f2e8;">
  <div style="font-family:Georgia,serif;font-size:25px;line-height:1.25;">Александр Лихолетов</div>
  <div style="margin-top:7px;font-size:10px;letter-spacing:2px;text-transform:uppercase;color:#d8b49e;">Новое обращение с сайта</div>
</td></tr>
<tr><td style="padding:30px 34px 12px;">
  <div style="font-size:11px;letter-spacing:1.8px;text-transform:uppercase;color:#a75f43;font-weight:bold;">Заявка с формы обратной связи</div>
  <h1 style="margin:10px 0 22px;font-family:Georgia,serif;font-size:28px;line-height:1.25;font-weight:normal;color:#292923;">' . $nameHtml . '</h1>
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="border-collapse:collapse;">
    <tr><td style="padding:13px 0;border-top:1px solid #e8dfd3;font-size:12px;color:#81796f;width:145px;">Имя отправителя</td><td style="padding:13px 0;border-top:1px solid #e8dfd3;font-size:14px;color:#292923;font-weight:bold;">' . $nameHtml . '</td></tr>
    <tr><td style="padding:13px 0;border-top:1px solid #e8dfd3;font-size:12px;color:#81796f;">Электронная почта</td><td style="padding:13px 0;border-top:1px solid #e8dfd3;font-size:14px;"><a href="mailto:' . $emailHtml . '" style="color:#a75f43;text-decoration:none;">' . $emailHtml . '</a></td></tr>
    <tr><td style="padding:13px 0;border-top:1px solid #e8dfd3;font-size:12px;color:#81796f;">Получено</td><td style="padding:13px 0;border-top:1px solid #e8dfd3;font-size:13px;color:#292923;">' . h($sentAt) . '</td></tr>
  </table>
</td></tr>
<tr><td style="padding:10px 34px 26px;">
  <div style="margin-bottom:10px;font-size:11px;letter-spacing:1.5px;text-transform:uppercase;color:#a75f43;font-weight:bold;">Текст обращения</div>
  <div style="padding:20px 22px;background:#f5f0e8;border-left:3px solid #a75f43;font-family:Georgia,serif;font-size:16px;line-height:1.7;color:#393a34;overflow-wrap:anywhere;">' . $messageHtml . '</div>
</td></tr>
<tr><td style="padding:0 34px 30px;">
  <div style="margin-bottom:12px;font-size:11px;letter-spacing:1.5px;text-transform:uppercase;color:#a75f43;font-weight:bold;">Отметки формы и согласия</div>
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="border-collapse:collapse;background:#fbf8f2;">
    <tr><td style="padding:10px 13px;border-bottom:1px solid #e8dfd3;font-size:12px;color:#625f57;">Согласие на обработку персональных данных</td><td align="right" style="padding:10px 13px;border-bottom:1px solid #e8dfd3;font-size:12px;color:#38724a;font-weight:bold;">' . $personalText . '</td></tr>
    <tr><td style="padding:10px 13px;border-bottom:1px solid #e8dfd3;font-size:12px;color:#625f57;">Ознакомление с политикой</td><td align="right" style="padding:10px 13px;border-bottom:1px solid #e8dfd3;font-size:12px;color:#38724a;font-weight:bold;">' . $policyText . '</td></tr>
    <tr><td style="padding:10px 13px;font-size:12px;color:#625f57;">Согласие на информационную рассылку</td><td align="right" style="padding:10px 13px;font-size:12px;color:#625f57;font-weight:bold;">' . $newsletterText . '</td></tr>
  </table>
  <div style="margin-top:22px;"><a href="mailto:' . $emailHtml . '" style="display:inline-block;padding:13px 21px;background:#a75f43;color:#ffffff;text-decoration:none;font-size:12px;font-weight:bold;letter-spacing:.5px;">ОТВЕТИТЬ ОТПРАВИТЕЛЮ&nbsp; ↗</a></div>
</td></tr>
<tr><td style="padding:19px 34px;background:#f0e9df;border-top:1px solid #e4dacc;font-size:10px;line-height:1.6;color:#82796e;">Это автоматическое уведомление с сайта ' . h($siteTitle) . '. Не отвечайте на это письмо напрямую — используйте кнопку ответа отправителю.</td></tr>
</table>
</body></html>';

$plain = "Новое обращение с сайта Александра Лихолетова\n\n"
    . "Имя: {$name}\nЭлектронная почта: {$email}\nПолучено: {$sentAt}\n\n"
    . "Сообщение:\n{$message}\n\n"
    . "Согласие на обработку персональных данных: {$personalText}\n"
    . "Ознакомление с политикой: {$policyText}\n"
    . "Согласие на информационную рассылку: {$newsletterText}\n";

$boundary = '=_liholetov_' . bin2hex(random_bytes(12));
$headers = [
    'MIME-Version: 1.0',
    'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
    'From: ' . (string)($config['sender_name'] ?? 'Сайт Александра Лихолетова') . ' <' . $from . '>',
    'Reply-To: ' . $email,
    'X-Mailer: PHP/' . PHP_VERSION,
];

$body = "--{$boundary}\r\n"
    . "Content-Type: text/plain; charset=UTF-8\r\n"
    . "Content-Transfer-Encoding: 8bit\r\n\r\n"
    . $plain . "\r\n"
    . "--{$boundary}\r\n"
    . "Content-Type: text/html; charset=UTF-8\r\n"
    . "Content-Transfer-Encoding: 8bit\r\n\r\n"
    . $html . "\r\n"
    . "--{$boundary}--\r\n";

$sent = @mail($recipient, $subject, $body, implode("\r\n", $headers));
if (!$sent) {
    respond(500, ['success' => false, 'message' => 'Почтовый сервер не принял сообщение. Проверьте настройки почты на хостинге или используйте SMTP.']);
}

$_SESSION['last_submit'] = $now;
$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
respond(200, ['success' => true]);
