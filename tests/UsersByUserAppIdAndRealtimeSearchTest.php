<?php

/**
 * Users::findByUserAppId and Users::realtimeSearch: the request each one sends and what each
 * returns, plus Users::search, which shares realtimeSearch's mapping. Guzzle's MockHandler, no network.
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

function refusedWithoutRequest(callable $call, $label)
{
    try {
        $call(mockedClient([], $history)->users);
        check(false, "$label is refused");
    } catch (\InvalidArgumentException $e) {
        check($history === [], "$label is refused without a request");
    }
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
    refusedWithoutRequest(function ($users) use ($invalid) { return $users->findByUserAppId($invalid); }, 'an id that is not a positive integer (' . var_export($invalid, true) . ')');
}

echo "realtimeSearch\n";

$payload = '{"code":"ok","payload":[{"userapp_id":1,"email":"ana@x.com"},{"userapp_id":2,"email":"ana@x.com.ar"}]}';
$result  = mockedClient([new Response(200, [], $payload)], $history)->users->realtimeSearch('ana@x.com', 100);

check($history[0]['request']->getUri()->getPath() === '/apiv3/users/realtime-search', 'sends GET /users/realtime-search');
check(query($history[0]) === ['search' => 'ana@x.com', 'limit' => '100'], 'sends search and limit');
check(is_array($result) && count($result) === 2 && $result[1] instanceof UserModel && $result[1]->getUserappId() === 2, 'returns one UserModel per customer, prefix matches included');

mockedClient([new Response(200, [], '{"code":"ok","payload":[]}')], $history)->users->realtimeSearch('ana@x.com');
check(query($history[0])['limit'] === '25', 'asks for 25 by default, like the API');

check(mockedClient([new Response(200, [], '{"code":"ok"}')], $history)->users->realtimeSearch('ana') === false, 'returns false when the answer has no payload');

// A capped page would be taken as the whole answer.
foreach ([0, 101] as $limit) {
    refusedWithoutRequest(function ($users) use ($limit) { return $users->realtimeSearch('ana@x.com', $limit); }, "a limit outside 1-100 ($limit)");
}
// The API skips '' and '0' with an empty page that would read as no match; blanks find nobody useful.
foreach (['', '   ', null, '0'] as $search) {
    refusedWithoutRequest(function ($users) use ($search) { return $users->realtimeSearch($search); }, 'a blank or falsy search (' . var_export($search, true) . ')');
}

echo "search\n";

$models = mockedClient([new Response(200, [], $payload)], $history)->users->search(0, 25, 'ana');
check(is_array($models) && count($models) === 2 && $models[0] instanceof UserModel && $models[0]->getUserappId() === 1, 'returns one UserModel per customer, like realtimeSearch');
check(mockedClient([new Response(200, [], '{"code":"ok"}')], $history)->users->search() === false, 'returns false when the answer has no payload');

echo "\n---\nPassed: $passed\nFailed: $failed\n";
exit($failed > 0 ? 1 : 0);
