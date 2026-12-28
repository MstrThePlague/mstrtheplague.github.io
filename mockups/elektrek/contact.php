<?php
/*
 * Emails enquiries from the contact form. Needs PHP 7.2 or later.
 *
 * Upload this next to the page that has the form. FROM must be a real mailbox
 * on the website's own domain, or the message may be rejected or marked as spam.
 * Nothing is saved on the server.
 */

declare(strict_types=1);

const TO = 'info@elektrek.co.uk';
const FROM = 'info@elektrek.co.uk';

// Replies with JSON to the page's script, or a plain page if scripts are off.
function finish(int $status, string $message): void
{
    http_response_code($status);
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');

    if (strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $status === 200, 'message' => $message]);
    } else {
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="en-GB"><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>ElekTrek</title><p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8')
            . '</p><p><a href="./">Back to the website</a></p></html>';
    }
    exit;
}

// Returns a trimmed form value, or '' if it is missing or isn't valid text.
function field(string $name): string
{
    $value = $_POST[$name] ?? '';
    return is_string($value) && preg_match('//u', $value) === 1 ? trim($value) : '';
}

function one_line(string $value): string
{
    return trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $value));
}

function too_long(string $value, int $limit): bool
{
    return preg_match_all('/./us', $value) > $limit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    finish(405, 'Please use the contact form on the website.');
}

// Only accept the form from this website.
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$host = strtolower((string) preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
if ($origin !== '' && strtolower((string) parse_url($origin, PHP_URL_HOST)) !== $host) {
    finish(403, 'Please use the contact form on the website.');
}

// People can't see this field, so only spam bots fill it in.
if (field('leave_blank') !== '') {
    finish(200, 'Thank you. Your message has been sent.');
}

$name = one_line(field('name'));
$contact = one_line(field('contact'));
$message = str_replace("\r\n", "\n", field('message')); // browsers count a line break as one character

if ($name === '' || $contact === '' || $message === '' || field('consent') !== 'yes') {
    finish(422, 'Please fill in all the required fields.');
}
if (too_long($name, 100) || too_long($contact, 150) || too_long($message, 5000)) {
    finish(422, 'Your message is too long. Please shorten it and try again.');
}

$headers = [
    'From' => 'ElekTrek website <' . FROM . '>',
    'MIME-Version' => '1.0',
    'Content-Type' => 'text/plain; charset=UTF-8',
    'Content-Transfer-Encoding' => 'base64',
];
// If they left an email address, pressing Reply goes straight to them.
if (filter_var($contact, FILTER_VALIDATE_EMAIL) !== false) {
    $headers['Reply-To'] = $contact;
}

$body = "Name: $name\r\nEmail or phone: $contact\r\n\r\n$message\r\n";

if (!mail(TO, 'Website enquiry', chunk_split(base64_encode($body)), $headers, '-f' . FROM)) {
    finish(500, 'Sorry, your message could not be sent.');
}
finish(200, 'Thank you. Your message has been sent.');
