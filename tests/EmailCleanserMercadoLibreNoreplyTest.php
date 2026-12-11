<?php

/**
 * MercadoLibre's noreply address is no customer's inbox: sanitize() rejects any email ending in
 * noreply@mercadolibre.com, in any case, so UserModel keeps it with mailing disabled. A purchase's
 * customer, which has no mailing setting, keeps it as generic, like MercadoLibre's proxy addresses.
 * Every other @mercadolibre.com address goes through the usual validation.
 *
 * Run: php tests/EmailCleanserMercadoLibreNoreplyTest.php
 */

spl_autoload_register(function ($class) {
    $prefix = 'WoowUpV2\\';
    if (strpos($class, $prefix) !== 0) {
        return;
    }
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

use WoowUpV2\DataQuality\EmailCleanser;
use WoowUpV2\Models\PurchaseCustomerModel;
use WoowUpV2\Models\UserModel;

// setEmail() warns with E_USER_WARNING when it rejects an email.
set_error_handler(function ($errno) {
    return $errno === E_USER_WARNING;
});

$passed = 0;
$failed = 0;

function check($cond, $msg)
{
    global $passed, $failed;
    if ($cond) { $passed++; echo "  OK   $msg\n"; }
    else       { $failed++; echo "  FAIL $msg\n"; }
}

$cleanser = new EmailCleanser();

$expected = [
    'noreply@mercadolibre.com'          => false,
    'NoReply@MercadoLibre.COM'          => false,
    '  noreply@mercadolibre.com '       => false,
    'ventas.noreply@mercadolibre.com'   => false,
    'juan@mercadolibre.com'             => 'juan@mercadolibre.com',
    'noreply.ventas@mercadolibre.com'   => 'noreply.ventas@mercadolibre.com',
    'noreply@mercadolibre.com.ar'       => 'noreply@mercadolibre.com.ar',
    'no@mercadolibre.com'               => EmailCleanser::INVALID_EMAIL,
];

foreach ($expected as $email => $want) {
    $got = $cleanser->sanitize($email);
    check($got === $want, var_export($email, true) . ' -> ' . var_export($got, true));
}

$user = (new UserModel())->setDocument('30123456')->setEmail('NoReply@MercadoLibre.com');
$user->validate();
$data = json_decode(json_encode($user), true);
check(($data['email'] ?? null) === 'NoReply@MercadoLibre.com', 'UserModel keeps the email (' . var_export($data['email'] ?? null, true) . ')');
check(($data['mailing_enabled'] ?? null) === 'disabled', 'and disables its mailing (' . var_export($data['mailing_enabled'] ?? null, true) . ')');

$customer = (new PurchaseCustomerModel())->setDocument('30123456')->setEmail('NoReply@MercadoLibre.com');
check($customer->getEmail() === 'noreply@mercadolibre.com', 'PurchaseCustomerModel keeps the email (' . var_export($customer->getEmail(), true) . ')');
check($customer->getEmailStatus() === PurchaseCustomerModel::STATUS_GENERIC, 'as generic (' . var_export($customer->getEmailStatus(), true) . ')');

echo "\n$passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);
