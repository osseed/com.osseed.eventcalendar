<?php

require __DIR__ . '/test-helpers.php';

$username = getenv('DRUPAL_USERNAME');
$password = getenv('DRUPAL_PASSWORD');

$eventId = 1;
$payload = '<img src=x onerror=window.__ec032Xss=1>';
$testMarker = 'EC032_XSS_TEST';

if (!$username || !$password) {
    fwrite(STDERR, "Set DRUPAL_USERNAME and DRUPAL_PASSWORD before running.\n");
    exit(1);
}

$browser = ecBrowser();
$descriptionChanged = false;
$originalDescription = null;
$testPassed = false;

$settingsUrl = ecBaseUrl() .
    '/civicrm/event/manage/settings?reset=1&action=update&id=' . $eventId;

try {
    $page = $browser->newPage();

    echo "STEP 1: Logging in to Drupal...\n";

    $page->goto(ecBaseUrl() . '/user/login');
    $page->locator('#edit-name')->fill($username);
    $page->locator('#edit-pass')->fill($password);
    $page->locator('form#user-login-form input[name="op"]')->click();
    $page->waitForLoadState('load');

    echo "PASS: Login completed.\n";

    echo "STEP 2: Opening event settings...\n";

    $page->goto($settingsUrl);
    $page->waitForLoadState('load');

    $page->locator('#tab_location a')->evaluate('(element) => element.click()');
    $page->waitForLoadState('load');

    $page->locator('#tab_settings a')->evaluate('(element) => element.click()');
    $page->waitForLoadState('load');

    if ($page->locator('#description')->count() !== 1) {
        echo 'DEBUG URL: ' . $page->url() . "\n";
        echo 'DEBUG PAGE: ' . substr($page->locator('body')->innerText(), 0, 1500) . "\n";
        throw new Exception('Description field was not found.');
    }

    $originalDescription = $page->locator('#description')->evaluate(
        '(element) => element.value'
    );

    echo "PASS: Original description captured.\n";

    echo "STEP 3: Injecting stored XSS payload...\n";

    $page->locator('#description')->fill($payload);
    $descriptionChanged = true;

    $page->locator('#_qf_EventInfo_upload-bottom')->click();
    $page->waitForLoadState('load');

    echo "PASS: Payload submitted.\n";

    echo "STEP 4: Reopening event and checking XSS...\n";

    $page->goto(ecBaseUrl() . '/civicrm/event/info?id=' . $eventId . '&reset=1');
    $page->waitForLoadState('load');

    $executed = $page->evaluate(
        '() => window.__ec032Xss === 1'
    );

    $activePayload = $page->locator('img[onerror*="__ec032Xss"]')->evaluateAll('(elements) => elements.length');

    if ($executed || $activePayload > 0) {
        throw new Exception('XSS payload executed or rendered as an active image.');
    }

    echo "PASS: No XSS execution or active injected image detected.\n";

    $testPassed = true;

} catch (Throwable $e) {
    fwrite(STDERR, "\nFAIL: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n");

} finally {

    if ($descriptionChanged && $originalDescription !== null) {
        echo "STEP 5: Restoring original description...\n";

        try {
            $page->goto($settingsUrl);
            $page->waitForLoadState('load');

            $page->locator('#tab_location a')->evaluate('(element) => element.click()');
            $page->waitForLoadState('load');

            $page->locator('#tab_settings a')->evaluate('(element) => element.click()');
            $page->waitForLoadState('load');

            $page->locator('#description')->fill($originalDescription);
            $page->locator('#_qf_EventInfo_upload-bottom')->click();
            $page->waitForLoadState('load');

            $page->goto($settingsUrl);
            $page->waitForLoadState('load');

            $page->locator('#tab_location a')->evaluate('(element) => element.click()');
            $page->waitForLoadState('load');

            $page->locator('#tab_settings a')->evaluate('(element) => element.click()');
            $page->waitForLoadState('load');

            $restoredDescription = $page->locator('#description')->evaluate(
                '(element) => element.value'
            );

            if ($restoredDescription !== $originalDescription) {
                throw new Exception('Original description restoration could not be verified.');
            }

            echo "PASS: Original description restored and verified.\n";

        } catch (Throwable $restoreError) {
            fwrite(STDERR, "RESTORATION ERROR: " . $restoreError->getMessage() . "\n");
            $testPassed = false;
        }
    }

    $browser->close();
}

if ($testPassed) {
    echo "\nEC-032: PASS\n";
    exit(0);
}

echo "\nEC-032: FAIL\n";
exit(1);
