<?php

/**
 * UserModel::setEmail tags Microsoft addresses like Gmail ones when
 * DataCleanser::configureGlobalMicrosoftValidation(true) is set.
 *
 * Run: php tests/UserModelMicrosoftEmailTagsTest.php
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

use WoowUpV2\DataQuality\DataCleanser;
use WoowUpV2\Models\UserModel;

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

function userWithEmail(string $email): UserModel
{
    $user = new UserModel();
    $user->setDocument('30111222');
    $user->setEmail($email);
    return $user;
}

function tags(UserModel $user): array
{
    return array_filter(explode(',', (string) $user->getTags()));
}

$emailTags = ['email_validated', 'email_cleaned', 'email_rejected'];

echo "\n--- Microsoft on ---\n";
DataCleanser::configureGlobalMicrosoftValidation(true);

$user = userWithEmail('ana@hotmail.com');
check(tags($user) === ['email_validated'], 'ana@hotmail.com is validated (' . $user->getTags() . ')');

$user = userWithEmail('maria@hotmial.com.ar');
check($user->getEmail() === 'maria@hotmail.com.ar', 'hotmial.com.ar is fixed (' . $user->getEmail() . ')');
check(tags($user) === ['email_cleaned'], 'and tagged cleaned (' . $user->getTags() . ')');

$user = userWithEmail('123juan@hotmail.com');
check(tags($user) === ['email_rejected'], '123juan@hotmail.com is rejected (' . $user->getTags() . ')');
$user->validate();
check($user->getMailingEnabled() === 'disabled', 'and its mailing disabled');

echo "\n--- Microsoft off ---\n";
DataCleanser::configureGlobalMicrosoftValidation(false);
$user = userWithEmail('ana@hotmail.com');
check(array_intersect(tags($user), $emailTags) === [], 'ana@hotmail.com gets no email tag (' . $user->getTags() . ')');

echo "\n$passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);
