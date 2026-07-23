<?php

declare(strict_types=1);

date_default_timezone_set('America/Santiago');

/*
|--------------------------------------------------------------------------
| Configuración
|--------------------------------------------------------------------------
|
| Crea esta cuenta de correo en cPanel o cambia las direcciones por
| una cuenta existente perteneciente al mismo dominio.
|
*/

const RECIPIENT_EMAIL = 'contacto@miradorvallelosfosiles.cl';
const SENDER_EMAIL = 'contacto@miradorvallelosfosiles.cl';

const MAX_REQUEST_SIZE = 25000;
const RATE_LIMIT_MAX_ATTEMPTS = 5;
const RATE_LIMIT_WINDOW_SECONDS = 600;

/*
|--------------------------------------------------------------------------
| Encabezados de respuesta
|--------------------------------------------------------------------------
*/

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");

/*
|--------------------------------------------------------------------------
| Funciones auxiliares
|--------------------------------------------------------------------------
*/

function respond(
    int $statusCode,
    bool $success,
    string $message
): never {
    http_response_code($statusCode);

    echo json_encode(
        [
            'success' => $success,
            'message' => $message,
        ],
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES |
        JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

function postValue(string $key): string
{
    $value = $_POST[$key] ?? '';

    if (is_array($value)) {
        return '';
    }

    return trim((string) $value);
}

function textLength(string $value): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($value, 'UTF-8');
    }

    return strlen($value);
}

function normalizeSingleLine(string $value): string
{
    $value = strip_tags($value);
    $value = str_replace("\0", '', $value);

    $normalized = preg_replace(
        '/[\r\n\t\s]+/u',
        ' ',
        $value
    );

    return trim($normalized ?? $value);
}

function normalizeMessage(string $value): string
{
    $value = strip_tags($value);
    $value = str_replace("\0", '', $value);
    $value = str_replace(["\r\n", "\r"], "\n", $value);

    return trim($value);
}

function requestOriginIsAllowed(): bool
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';

    /*
     * Algunas solicitudes legítimas no incluyen Origin.
     */
    if ($origin === '') {
        return true;
    }

    $originHost = parse_url(
        $origin,
        PHP_URL_HOST
    );

    if (!is_string($originHost)) {
        return false;
    }

    $allowedHosts = [
        'miradorvallelosfosiles.cl',
        'www.miradorvallelosfosiles.cl',
    ];

    return in_array(
        strtolower($originHost),
        $allowedHosts,
        true
    );
}

function rateLimitExceeded(string $ip): bool
{
    if ($ip === '') {
        return false;
    }

    $directory =
        sys_get_temp_dir() .
        DIRECTORY_SEPARATOR .
        'mirador-valle-los-fosiles-form';

    if (
        !is_dir($directory) &&
        !@mkdir($directory, 0700, true) &&
        !is_dir($directory)
    ) {
        /*
         * Si el hosting no permite escribir en temporales,
         * el formulario continúa funcionando.
         */
        return false;
    }

    $file =
        $directory .
        DIRECTORY_SEPARATOR .
        hash('sha256', $ip) .
        '.json';

    $handle = @fopen($file, 'c+');

    if ($handle === false) {
        return false;
    }

    $exceeded = false;

    if (@flock($handle, LOCK_EX)) {
        rewind($handle);

        $contents = stream_get_contents($handle);

        $attempts = json_decode(
            $contents !== false ? $contents : '[]',
            true
        );

        if (!is_array($attempts)) {
            $attempts = [];
        }

        $currentTime = time();
        $cutoff = $currentTime - RATE_LIMIT_WINDOW_SECONDS;

        $attempts = array_values(
            array_filter(
                $attempts,
                static function (mixed $timestamp) use ($cutoff): bool {
                    return
                        is_numeric($timestamp) &&
                        (int) $timestamp >= $cutoff;
                }
            )
        );

        if (count($attempts) >= RATE_LIMIT_MAX_ATTEMPTS) {
            $exceeded = true;
        } else {
            $attempts[] = $currentTime;

            rewind($handle);
            ftruncate($handle, 0);

            fwrite(
                $handle,
                json_encode($attempts)
            );

            fflush($handle);
        }

        flock($handle, LOCK_UN);
    }

    fclose($handle);

    return $exceeded;
}

/*
|--------------------------------------------------------------------------
| Validación de la solicitud
|--------------------------------------------------------------------------
*/

$requestMethod = $_SERVER['REQUEST_METHOD'] ?? '';

if ($requestMethod !== 'POST') {
    header('Allow: POST');

    respond(
        405,
        false,
        'Método no permitido.'
    );
}

$contentLength = (int) (
    $_SERVER['CONTENT_LENGTH'] ?? 0
);

if ($contentLength > MAX_REQUEST_SIZE) {
    respond(
        413,
        false,
        'La solicitud es demasiado grande.'
    );
}

if (!requestOriginIsAllowed()) {
    respond(
        403,
        false,
        'La solicitud no está autorizada.'
    );
}

/*
|--------------------------------------------------------------------------
| Honeypot antispam
|--------------------------------------------------------------------------
*/

$honeypot = postValue('website');

if ($honeypot !== '') {
    /*
     * El bot recibe un éxito aparente, pero el correo no se envía.
     */
    respond(
        200,
        true,
        'Tu solicitud fue enviada correctamente.'
    );
}

/*
|--------------------------------------------------------------------------
| Recuperación y limpieza de datos
|--------------------------------------------------------------------------
*/

$nombre = normalizeSingleLine(
    postValue('nombre')
);

$correo = normalizeSingleLine(
    postValue('correo')
);

$telefono = normalizeSingleLine(
    postValue('telefono')
);

$mensaje = normalizeMessage(
    postValue('mensaje')
);

$privacidad = postValue('privacidad');

/*
|--------------------------------------------------------------------------
| Validaciones
|--------------------------------------------------------------------------
*/

if (
    textLength($nombre) < 2 ||
    textLength($nombre) > 80
) {
    respond(
        422,
        false,
        'Ingresa un nombre válido.'
    );
}

if (
    textLength($correo) > 120 ||
    filter_var(
        $correo,
        FILTER_VALIDATE_EMAIL
    ) === false
) {
    respond(
        422,
        false,
        'Ingresa un correo electrónico válido.'
    );
}

if (
    $telefono !== '' &&
    (
        textLength($telefono) < 6 ||
        textLength($telefono) > 30 ||
        preg_match(
            '/^[0-9+\s().-]+$/',
            $telefono
        ) !== 1
    )
) {
    respond(
        422,
        false,
        'Ingresa un teléfono válido.'
    );
}

if (
    textLength($mensaje) < 10 ||
    textLength($mensaje) > 1500
) {
    respond(
        422,
        false,
        'El mensaje debe tener entre 10 y 1.500 caracteres.'
    );
}

if ($privacidad !== 'aceptada') {
    respond(
        422,
        false,
        'Debes autorizar el uso de tus datos para enviar la solicitud.'
    );
}

/*
|--------------------------------------------------------------------------
| Limitación de solicitudes
|--------------------------------------------------------------------------
*/

$remoteIp = (string) (
    $_SERVER['REMOTE_ADDR'] ?? ''
);

if (rateLimitExceeded($remoteIp)) {
    respond(
        429,
        false,
        'Se han realizado demasiados envíos. Espera unos minutos antes de intentarlo nuevamente.'
    );
}

/*
|--------------------------------------------------------------------------
| Construcción del correo
|--------------------------------------------------------------------------
*/

$fecha = date('d-m-Y H:i:s');

$telefonoTexto =
    $telefono !== ''
        ? $telefono
        : 'No informado';

$mailBody =
    "NUEVA SOLICITUD DE CONTACTO\r\n" .
    "Mirador Valle Los Fósiles\r\n" .
    "========================================\r\n\r\n" .

    "Nombre: {$nombre}\r\n" .
    "Correo: {$correo}\r\n" .
    "Teléfono: {$telefonoTexto}\r\n" .
    "Fecha: {$fecha}\r\n\r\n" .

    "MENSAJE\r\n" .
    "----------------------------------------\r\n" .
    "{$mensaje}\r\n" .
    "----------------------------------------\r\n\r\n" .

    "Este correo fue enviado desde el formulario web de " .
    "Mirador Valle Los Fósiles.\r\n";

$subjectText =
    '[Web Mirador Valle Los Fósiles] Nueva consulta';

$encodedSubject =
    '=?UTF-8?B?' .
    base64_encode($subjectText) .
    '?=';

$encodedName =
    '=?UTF-8?B?' .
    base64_encode($nombre) .
    '?=';

$safeEmail = str_replace(
    ["\r", "\n"],
    '',
    $correo
);

/*
|--------------------------------------------------------------------------
| Encabezados del correo
|--------------------------------------------------------------------------
*/

$headers = [
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'Content-Transfer-Encoding: 8bit',

    'From: Mirador Valle Los Fósiles <' .
    SENDER_EMAIL .
    '>',

    'Sender: ' .
    SENDER_EMAIL,

    'Reply-To: ' .
    $encodedName .
    ' <' .
    $safeEmail .
    '>',

    'Date: ' .
    date(DATE_RFC2822),

    'X-Mailer: PHP/' .
    phpversion(),
];

$additionalParameters =
    '-f' .
    SENDER_EMAIL;

/*
|--------------------------------------------------------------------------
| Envío
|--------------------------------------------------------------------------
*/

if (!function_exists('mail')) {
    respond(
        500,
        false,
        'El servicio de correo no se encuentra disponible.'
    );
}

$sent = mail(
    RECIPIENT_EMAIL,
    $encodedSubject,
    $mailBody,
    implode("\r\n", $headers),
    $additionalParameters
);

if (!$sent) {
    $lastError = error_get_last();

    error_log(
        '[Mirador Valle Los Fósiles] Falló mail(): ' .
        (
            $lastError['message'] ??
            'Error no informado'
        )
    );

    respond(
        500,
        false,
        'El servidor recibió tu solicitud, pero no pudo enviar el correo.'
    );
}

respond(
    200,
    true,
    'Tu solicitud fue enviada correctamente. Nos pondremos en contacto contigo.'
);