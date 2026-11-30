<?php
/**
 * Email notifications (PHPMailer, bundled in lib/PHPMailer).
 *
 * To enable with Gmail:
 *   1. Turn on 2-Step Verification for your Google account.
 *   2. Create an "App password" at https://myaccount.google.com/apppasswords
 *   3. Put your Gmail address and the 16-character app password below.
 *   4. Set MAIL_ENABLED to true.
 *
 * While disabled, notifications still appear in the bell icon inside the app.
 */
define('MAIL_ENABLED',   false);
define('MAIL_HOST',      'smtp.gmail.com');
define('MAIL_PORT',      587);
define('MAIL_USERNAME',  'your-email@gmail.com');
define('MAIL_PASSWORD',  'your-app-password');
define('MAIL_FROM',      'your-email@gmail.com');
define('MAIL_FROM_NAME', 'EMS HR Team');
