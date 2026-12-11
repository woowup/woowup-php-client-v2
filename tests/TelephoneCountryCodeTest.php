<?php

/**
 * TelephoneFormatter with the account's country: the same phone must come out in the same format
 * whether the source sends it local ("3001234567"), with the code ("573001234567") or with "+".
 * Ecuador local numbers carry a trunk 0 that goes away with the code.
 *
 * The Account::country() cases need Guzzle: vendor/autoload.php, or the autoloader passed in
 * GUZZLE_AUTOLOAD; they are skipped otherwise.
 *
 * Run: php tests/TelephoneCountryCodeTest.php
 */

$srcAutoload = function ($class) {
    $prefix = 'WoowUpV2\\';
    if (strpos($class, $prefix) !== 0) {
        return;
    }
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
};
spl_autoload_register($srcAutoload);

use WoowUpV2\DataQuality\DataCleanser;
use WoowUpV2\DataQuality\Formatters\TelephoneFormatter;
use WoowUpV2\DataQuality\TelephoneCleanser;
use WoowUpV2\Models\PurchaseCustomerModel;

$passed = 0;
$failed = 0;

function check($cond, $msg)
{
    global $passed, $failed;
    if ($cond) { $passed++; echo "  OK   $msg\n"; }
    else       { $failed++; echo "  FAIL $msg\n"; }
}

function checkSanitize($country, array $table)
{
    $cleanser = new TelephoneCleanser($country);
    foreach ($table as $raw => $expected) {
        $got = $cleanser->sanitize((string) $raw);
        check($got === $expected, "$country sanitize: '$raw' → " . var_export($expected, true) . " (got " . var_export($got, true) . ")");
    }
}

function checkClean(array $table)
{
    $formatter = new TelephoneFormatter();
    foreach ($table as $raw => $expected) {
        $got = $formatter->clean((string) $raw);
        check($got === $expected, "clean: '$raw' → '$expected' (got '$got')");
    }
}

echo "\n-- Colombia --\n";
checkSanitize('COL', [
    '3148672905'        => '+573148672905',
    '+57 314 867 2905'  => '+573148672905',
    '573148672905'      => '+573148672905',
    '0057 3148672905'   => '+573148672905',
    '+5491134857261'    => '+5491134857261',
    '5718472905'        => '+5718472905',
    '57 1 8472905'      => '+5718472905',
    '5730012345'        => '+5730012345',
]);

echo "\n-- Ecuador --\n";
checkSanitize('ECU', [
    '0983029147'       => '+593983029147',
    '983029147'        => '+593983029147',
    '+593983029147'    => '+593983029147',
    '022618397'        => '+59322618397',
    '59812345'         => '+59359812345',
    '033331234'        => '+59333331234',
]);

echo "\n-- Panama --\n";
checkSanitize('PAN', [
    '61234567'         => '+50761234567',
    '50761234567'      => '+50761234567',
    '+507 6123-4567'   => '+50761234567',
    '59812345'         => '+59812345',
    '2723456'          => false,
]);

echo "\n-- a local number that is fake without the code stays rejected --\n";
checkSanitize('COL', ['1234567890' => false, '3001234567' => false]);
checkSanitize('ECU', ['0987654321' => false, '56789012' => false, '54321098' => false]);

echo "\n-- no country, through TelephoneFormatter::clean(): as before --\n";
checkClean([
    '3001234567'   => '3001234567',
    '0987452163'   => '0987452163',
    '50761234567'  => '+50761234567',
]);

echo "\n-- the purchase customer model --\n";
DataCleanser::configureGlobalTelephoneCountry('ECU');
$customer = (new PurchaseCustomerModel())->setTelephone('0991234567');
DataCleanser::configureGlobalTelephoneCountry(null);
check($customer->getTelephone() === '+593991234567', 'customer.telephone = +593991234567');
check(($customer->getRaw()['telephone'] ?? null) === '0991234567', 'raw.telephone = the source value');
check(($customer->getRaw()['telephone_status'] ?? null) === 'cleaned', 'raw.telephone_status = cleaned');
check(DataCleanser::getGlobalTelephoneCountry() === null, 'the global country is cleared');

DataCleanser::configureGlobalTelephoneCountry('ecu');
$lowercase = (new PurchaseCustomerModel())->setTelephone('0991234567');
DataCleanser::configureGlobalTelephoneCountry(null);
check($lowercase->getTelephone() === '+593991234567', "country 'ecu' works as 'ECU'");

echo "\n-- Account::country() --\n";
$autoload = getenv('GUZZLE_AUTOLOAD') ?: __DIR__ . '/../vendor/autoload.php';
if (!is_file($autoload)) {
    echo "  SKIP no Guzzle (pass GUZZLE_AUTOLOAD)\n";
} else {
    require_once $autoload;
    spl_autoload_unregister($srcAutoload);
    spl_autoload_register($srcAutoload, true, true);

    $country = function ($response, $httpErrors) {
        $stack = \GuzzleHttp\HandlerStack::create(new \GuzzleHttp\Handler\MockHandler([$response]));
        $http  = new \GuzzleHttp\Client(['handler' => $stack, 'http_errors' => $httpErrors]);

        return (new \WoowUpV2\Endpoints\Account('https://api.woowup.com', 'apikey', $http))->country();
    };
    $ok = function ($payload) {
        return new \GuzzleHttp\Psr7\Response(200, [], json_encode(['payload' => $payload, 'code' => 'ok']));
    };

    foreach ([
        'country COL → COL'         => [$ok(['country' => 'COL']), 'COL'],
        'no country → null'         => [$ok(['app_id' => 1]), null],
        'lowercase country → null'  => [$ok(['country' => 'col']), null],
        '500 → null'                => [new \GuzzleHttp\Psr7\Response(500, [], '{}'), null],
        '400 thrown by the client → null' => [new \GuzzleHttp\Psr7\Response(400, [], '{}'), null, true],
        'network error → null'      => [new \GuzzleHttp\Exception\ConnectException('down', new \GuzzleHttp\Psr7\Request('GET', '/account')), null],
    ] as $label => $case) {
        check($country($case[0], $case[2] ?? false) === $case[1], $label);
    }

    $repeated = function (array $responses) {
        $stack   = \GuzzleHttp\HandlerStack::create(new \GuzzleHttp\Handler\MockHandler($responses));
        $account = new \WoowUpV2\Endpoints\Account('https://api.woowup.com', 'apikey', new \GuzzleHttp\Client(['handler' => $stack, 'http_errors' => false]));
        $account->country();

        return $account->country();
    };
    $down = new \GuzzleHttp\Exception\ConnectException('down', new \GuzzleHttp\Psr7\Request('GET', '/account'));
    check($repeated([$ok(['country' => 'COL'])]) === 'COL', 'second call reuses the first answer without another GET');
    check($repeated([$down, $ok(['country' => 'COL'])]) === 'COL', 'a failed GET is retried on the next call');
}

echo "\n$passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);
