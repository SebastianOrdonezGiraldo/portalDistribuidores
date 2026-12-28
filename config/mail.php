<?php

$legacyMailEncryption = strtolower((string) env('MAIL_ENCRYPTION', ''));
$legacyMailScheme = match ($legacyMailEncryption) {
    'ssl' => 'smtps',
    'tls' => 'tls',
    default => null,
};
$rawAppUrl = (string) env('APP_URL', 'http://localhost');
$appHost = parse_url($rawAppUrl, PHP_URL_HOST);

if (! is_string($appHost) || $appHost === '') {
    $appHost = parse_url('https://'.ltrim($rawAppUrl, '/'), PHP_URL_HOST);
}

if (! is_string($appHost) || $appHost === '') {
    $appHost = 'localhost';
}

$defaultEhloDomain = (string) env('MAIL_EHLO_DOMAIN', $appHost);

return [

    /*
    |--------------------------------------------------------------------------
    | Default Mailer
    |--------------------------------------------------------------------------
    |
    | This option controls the default mailer that is used to send all email
    | messages unless another mailer is explicitly specified when sending
    | the message. All additional mailers can be configured within the
    | "mailers" array. Examples of each type of mailer are provided.
    |
    */

    'default' => env('MAIL_MAILER', 'log'),

    /*
    |--------------------------------------------------------------------------
    | Mailer Configurations
    |--------------------------------------------------------------------------
    |
    | Here you may configure all of the mailers used by your application plus
    | their respective settings. Several examples have been configured for
    | you and you are free to add your own as your application requires.
    |
    | Laravel supports a variety of mail "transport" drivers that can be used
    | when delivering an email. You may specify which one you're using for
    | your mailers below. You may also add additional mailers if needed.
    |
    | Supported: "smtp", "sendmail", "mailgun", "ses", "ses-v2",
    |            "postmark", "resend", "log", "array",
    |            "failover", "roundrobin"
    |
    */

    'mailers' => [

        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_SCHEME', $legacyMailScheme),
            'url' => env('MAIL_URL'),
            'host' => env('MAIL_HOST', '127.0.0.1'),
            'port' => env('MAIL_PORT', 2525),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => (int) env('MAIL_TIMEOUT', 15),
            'local_domain' => $defaultEhloDomain,
        ],

        'ses' => [
            'transport' => 'ses',
        ],

        'postmark' => [
            'transport' => 'postmark',
            // 'message_stream_id' => env('POSTMARK_MESSAGE_STREAM_ID'),
            // 'client' => [
            //     'timeout' => 5,
            // ],
        ],

        'resend' => [
            'transport' => 'resend',
        ],

        'sendmail' => [
            'transport' => 'sendmail',
            'path' => env('MAIL_SENDMAIL_PATH', '/usr/sbin/sendmail -bs -i'),
        ],

        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        'array' => [
            'transport' => 'array',
        ],

        'failover' => [
            'transport' => 'failover',
            'mailers' => [
                'smtp',
                'log',
            ],
            'retry_after' => 60,
        ],

        'roundrobin' => [
            'transport' => 'roundrobin',
            'mailers' => [
                'ses',
                'postmark',
            ],
            'retry_after' => 60,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Global "From" Address
    |--------------------------------------------------------------------------
    |
    | You may wish for all emails sent by your application to be sent from
    | the same address. Here you may specify a name and address that is
    | used globally for all emails that are sent by your application.
    |
    */

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
        'name' => env('MAIL_FROM_NAME', 'Example'),
    ],

    'order_notification_to' => env('ORDER_NOTIFICATION_EMAIL_TO', env('ORDER_NOTIFICATION_EMAIL')),
    'order_notification_dispatch' => env('ORDER_NOTIFICATION_EMAIL_DISPATCH', 'sync'),

    /*
    | Las empresas nuevas se avisan a todos los asesores activos y también a este correo.
    | Los cambios de Razón Social o NIT van al asesor asignado; este correo es el respaldo.
    */
    'registration_notification_to' => (string) (env('REGISTRATION_NOTIFICATION_EMAIL_TO') ?: 'ventas@importcorporalmedical.com'),

    /*
    | Respaldo: solo recibe avisos de pago de Clientes Oro que no tengan un asesor activo asignado.
    */
    'gold_payment_receipt_notification_to' => (string) (env('GOLD_PAYMENT_RECEIPT_NOTIFICATION_EMAIL_TO') ?: 'administrador@icmtherapy.com'),

    /*
    | Respaldo: solo recibe avisos de pago de Clientes Plata que no tengan un asesor activo asignado.
    */
    'silver_payment_receipt_notification_to' => (string) (env('SILVER_PAYMENT_RECEIPT_NOTIFICATION_EMAIL_TO') ?: 'COMERCIAL@IMPORTCORPORALMEDICAL.COM'),

];
