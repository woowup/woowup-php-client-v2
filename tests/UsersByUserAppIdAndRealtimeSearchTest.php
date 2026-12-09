<?php

/**
 * Users::findByUserAppId and Users::realtimeSearch: the request each one sends and what each
 * returns, through Guzzle's MockHandler. No network.
 *
 * Needs Guzzle: it uses vendor/autoload.php when there is one, or the autoloader passed in
 * GUZZLE_AUTOLOAD, and is skipped otherwise.
 *
 * Run: php tests/UsersByUserAppIdAndRealtimeSearchTest.php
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

$autoload = getenv('GUZZLE_AUTOLOAD') ?: __DIR__ . '/../vendor/autoload.php';
if (!is_file($autoload)) {
    echo "-- SKIP: no Guzzle (pass GUZZLE_AUTOLOAD) --\n";
    exit(0);
}
require_once $autoload;
// In front of composer's: if that vendor carries another copy of WoowUpV2, src/ wins.
spl_autoload_register($srcAutoload, true, true);

use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Response;
use WoowUpV2\Models\UserModel;

$passed = 0;
$failed = 0;

function check($cond, $msg)
{
    global $passed, $failed;
    if ($cond) { $passed++; echo "  OK   $msg\n"; }
    else       { $failed++; echo "  FAIL $msg\n"; }
}

function mockedClient(array $responses, &$history)
{
    $history = [];
    $stack   = \GuzzleHttp\HandlerStack::create(new \GuzzleHttp\Handler\MockHandler($responses));
    $stack->push(\GuzzleHttp\Middleware::history($history));

    return new \WoowUpV2\Client('apikey', 'https://api.woowup.com', 'apiv3', new \GuzzleHttp\Client(['handler' => $stack]));
}

function query($transaction)
{
    parse_str($transaction['request']->getUri()->getQuery(), $query);

    return $query;
}

echo "findByUserAppId\n";

$found = mockedClient([new Response(200, [], '{"code":"ok","payload":{"userapp_id":123,"email":"ana@x.com"}}')], $history)->users->findByUserAppId(123);
check($history[0]['request']->getUri()->getPath() === '/apiv3/users/123', 'sends GET /users/{userapp_id} without base64');
check($found instanceof UserModel && $found->getUserappId() === 123, 'returns a UserModel, like find()');

try {
    mockedClient([new Response(404, [], '{"code":"not_found"}')], $history)->users->findByUserAppId(123);
    check(false, 'a 404 is thrown, like in find()');
} catch (RequestException $e) {
    check($e->getResponse()->getStatusCode() === 404, 'a 404 is thrown, like in find()');
}

foreach ([0, 'abc', -5, '12abc'] as $invalid) {
    try {
        mockedClient([], $history)->users->findByUserAppId($invalid);
        check(false, 'an id that is not a positive integer is refused: ' . var_export($invalid, true));
    } catch (\InvalidArgumentException $e) {
        check($history === [], 'an id that is not a positive integer is refused without a request: ' . var_export($invalid, true));
    }
}

echo "realtimeSearch\n";

$payload = '{"code":"ok","payload":[{"userapp_id":1,"email":"ana@x.com"},{"userapp_id":2,"email":"ana@x.com.ar"}]}';
$result  = mockedClient([new Response(200, [], $payload)], $history)->users->realtimeSearch('ana@x.com', 100);

check($history[0]['request']->getUri()->getPath() === '/apiv3/users/realtime-search', 'sends GET /users/realtime-search');
check(query($history[0]) === ['search' => 'ana@x.com', 'limit' => '100'], 'sends search and limit');
check(is_array($result) && count($result) === 2 && $result[1] instanceof UserModel && $result[1]->getUserappId() === 2, 'returns one UserModel per customer, prefix matches included');

mockedClient([new Response(200, [], '{"code":"ok","payload":[]}')], $history)->users->realtimeSearch('ana@x.com');
check(query($history[0])['limit'] === '25', 'asks for 25 by default, like the API');

foreach ([0, 101] as $limit) {
    try {
        mockedClient([], $history)->users->realtimeSearch('ana@x.com', $limit);
        check(false, "a limit outside 1-100 is refused: $limit");
    } catch (\InvalidArgumentException $e) {
        check($history === [], "a limit outside 1-100 is refused without a request, so an empty or capped page is never taken as the whole answer: $limit");
    }
}

echo "\n---\nPassed: $passed\nFailed: $failed\n";
exit($failed > 0 ? 1 : 0);
