<?php

spl_autoload_register(function ($class) {
    $prefix = 'App\\';
    $baseDir = __DIR__ . '/../../../../app/';
    if (strncmp($prefix, $class, strlen($prefix)) === 0) {
        $relative = substr($class, strlen($prefix));
        $file = $baseDir . str_replace('\\', '/', $relative) . '.php';
        if (file_exists($file)) {
            require_once $file;
        }
    }
});

use App\Domain\CRM\Entities\Customer;
use App\Domain\CRM\Entities\Property;
use App\Domain\CRM\Services\CustomerHealthScoreCalculator;
use App\Domain\CRM\ValueObjects\Address;
use App\Domain\CRM\ValueObjects\CommunicationPreferences;
use App\Domain\CRM\ValueObjects\EmailAddress;
use App\Domain\CRM\ValueObjects\HealthScore;
use App\Domain\CRM\ValueObjects\PhoneNumber;

$passed = 0;
$failed = 0;

function assertCondition(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] $msg\n";
    } else {
        $failed++;
        echo "  [FAIL] $msg\n";
    }
}

echo "Running PHP CRM Domain Tests...\n";

// 1. EmailAddress
$email = new EmailAddress('  John.Doe@Example.COM  ');
assertCondition($email->value === 'john.doe@example.com', "Email normalized to lowercase trimmed");
assertCondition((string)$email === 'john.doe@example.com', "Email string cast matches");

try {
    new EmailAddress('');
    assertCondition(false, "Empty email should throw");
} catch (InvalidArgumentException $e) {
    assertCondition(true, "Empty email throws InvalidArgumentException");
}

try {
    new EmailAddress('invalid-email');
    assertCondition(false, "Invalid email format should throw");
} catch (InvalidArgumentException $e) {
    assertCondition(true, "Invalid email format throws InvalidArgumentException");
}

$e1 = new EmailAddress('user@test.com');
$e2 = new EmailAddress('USER@test.com');
$e3 = new EmailAddress('other@test.com');
assertCondition($e1->equals($e2), "Email equals case-insensitively");
assertCondition(!$e1->equals($e3), "Email not equals different");

// 2. PhoneNumber
$phone = new PhoneNumber('+1 (555) 123-4567');
assertCondition($phone->value === '+15551234567', "Phone normalized with plus and digits");
assertCondition((string)$phone === '+15551234567', "Phone string cast matches");

try {
    new PhoneNumber('12345');
    assertCondition(false, "Short phone should throw");
} catch (InvalidArgumentException $e) {
    assertCondition(true, "Short phone throws InvalidArgumentException");
}

// 3. Address
$addr = new Address('123 Main St', 'Salt Lake City', 'UT', '84101');
assertCondition($addr->street === '123 Main St', "Street set correctly");
assertCondition($addr->getFullAddress() === '123 Main St, Salt Lake City, UT 84101', "Full address formatted");

try {
    new Address('');
    assertCondition(false, "Empty street should throw");
} catch (InvalidArgumentException $e) {
    assertCondition(true, "Empty street throws InvalidArgumentException");
}

$a1 = new Address('123 Main St', 'SLC', 'UT', '84101');
$a2 = new Address('123 main st', 'slc', 'ut', '84101');
assertCondition($a1->equals($a2), "Address equality case-insensitive");

// 4. CommunicationPreferences
$prefs = new CommunicationPreferences();
assertCondition($prefs->smsEnabled === true, "Default SMS enabled");
assertCondition($prefs->emailEnabled === true, "Default Email enabled");
assertCondition($prefs->isFullyOptedOut() === false, "Default not opted out");
assertCondition($prefs->optOutTimestamp === null, "Default opt-out timestamp null");

$optedOut = new CommunicationPreferences(false, false);
assertCondition($optedOut->isFullyOptedOut() === true, "Disabled SMS & Email is fully opted out");
assertCondition($optedOut->optOutTimestamp !== null, "Opt-out timestamp set automatically");

$reEnabled = $optedOut->withUpdatedChannels(true, false);
assertCondition($reEnabled->isFullyOptedOut() === false, "Re-enabled SMS is not opted out");
assertCondition($reEnabled->optOutTimestamp === null, "Re-enabling channel clears optOutTimestamp");

// 5. Customer Aggregate Root
$prop = new Property('prop-1', 'cust-1', new Address('456 Elm St', 'Provo', 'UT', '84601'));
$customer = new Customer(
    'cust-1',
    'tenant-1',
    'Jane Smith',
    null,
    new EmailAddress('jane@example.com'),
    new PhoneNumber('801-555-9876'),
    [$prop]
);
assertCondition($customer->id === 'cust-1', "Customer id matches");
assertCondition($customer->getName() === 'Jane Smith', "Customer name matches");
assertCondition($customer->getEmail()?->value === 'jane@example.com', "Customer email matches");
assertCondition(count($customer->getProperties()) === 1, "Customer has 1 property");
assertCondition($customer->getPreferences()->smsEnabled === true, "Customer default preferences");

try {
    new Customer('c1', 't1', '');
    assertCondition(false, "Empty customer name should throw");
} catch (InvalidArgumentException $e) {
    assertCondition(true, "Empty customer name throws InvalidArgumentException");
}

try {
    $customer->addProperty($prop);
    assertCondition(false, "Duplicate property should throw");
} catch (InvalidArgumentException $e) {
    assertCondition(true, "Duplicate property throws InvalidArgumentException");
}

$newPrefs = new CommunicationPreferences(false, false);
$event = $customer->updatePreferences($newPrefs);
assertCondition($customer->getPreferences()->isFullyOptedOut() === true, "Customer preferences updated");
assertCondition($event->customerId === 'cust-1', "Event customerId matches");
assertCondition($event->preferences->optOutTimestamp !== null, "Event preferences optOutTimestamp set");
assertCondition(count($customer->getDomainEvents()) === 1, "Domain event recorded on customer");

// 6. CustomerHealthScoreCalculator
$score1 = CustomerHealthScoreCalculator::calculate(2, true, false, 8.0);
assertCondition($score1->score === 55, "Score 1 calculation is 55");
assertCondition($score1->riskLevel === 'medium', "Score 1 risk level is medium");

$score2 = CustomerHealthScoreCalculator::calculate(3, false, false, 15.0);
assertCondition($score2->score === 5, "Score 2 calculation is 5");
assertCondition($score2->riskLevel === 'high', "Score 2 risk level is high");
assertCondition($score2->isHighRisk() === true, "Score 2 isHighRisk() is true");

$score3 = CustomerHealthScoreCalculator::calculate(0, true, true, 1.0);
assertCondition($score3->score === 100, "Score 3 calculation is 100");
assertCondition($score3->riskLevel === 'low', "Score 3 risk level is low");

echo "\nSummary: $passed passed, $failed failed.\n";
exit($failed > 0 ? 1 : 0);
