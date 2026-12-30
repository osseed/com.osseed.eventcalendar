<?php

require __DIR__ . '/test-helpers.php';

$eventId = getenv('EC_TEST_EVENT_ID');

if (!$eventId || !ctype_digit($eventId)) {
    fwrite(STDERR, "Set EC_TEST_EVENT_ID to the temporary test event ID.\n");
    exit(1);
}

$payload = '<img src=x onerror=window.__ec031Xss=1>';
$browser = ecBrowser();
$testPassed = false;

try {
    $page = $browser->newPage();

    echo "EC-031: Stored XSS protection test\n";

    // STEP 1: Open the calendar.
    echo "\nSTEP 1: Opening Event Calendar...\n";

    $page->goto(ecBaseUrl() . EC_CALENDAR_PATH);
    $page->locator('#calendar')->waitFor();

    echo "PASS: Calendar opened.\n";

    // STEP 2: Navigate to August 2027.
    echo "\nSTEP 2: Navigating to August 2027...\n";

    $heading = ecHeading($page);
    $current = ecParseHeading($heading);
    $target = new DateTimeImmutable('2027-08-01');
    $clicks = 0;

    while ($current->format('Y-m') !== '2027-08' && $clicks < 24) {
        $selector = $current < $target
            ? '#calendar .fc-next-button'
            : '#calendar .fc-prev-button';

        $page->locator($selector)->click();
        $heading = ecWaitForHeadingChange($page, $heading);
        $current = ecParseHeading($heading);
        $clicks++;
    }

    if ($current->format('Y-m') !== '2027-08') {
        throw new RuntimeException('Could not navigate to August 2027.');
    }

    echo "PASS: August 2027 calendar displayed.\n";

    // STEP 3: Verify the event title is rendered as text.
    echo "\nSTEP 3: Checking calendar event title...\n";

    $event = $page->locator('#calendar .fc-event')->filter([
        'hasText' => htmlspecialchars($payload, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
    ]);

    if ($event->count() !== 1) {
        throw new RuntimeException(
            'Expected the temporary test event exactly once in the calendar.'
        );
    }

    $calendarResult = $event->first()->evaluate(
        '(element) => ({
            text: element.textContent.trim(),
            imageCount: element.querySelectorAll("img").length,
            html: element.innerHTML
        })'
    );

    if ($calendarResult['text'] !== htmlspecialchars($payload, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) {
        throw new RuntimeException('Calendar title text does not match the payload.');
    }

    if ($calendarResult['imageCount'] !== 0) {
        throw new RuntimeException('An actual image element was created in the calendar title.');
    }

    if (stripos($calendarResult['html'], '&amp;lt;img') === false) {
        throw new RuntimeException('Calendar title does not appear to be HTML-escaped.');
    }

    echo "PASS: Calendar title is escaped and rendered as text.\n";

    // STEP 4: Open the event detail page.
    echo "\nSTEP 4: Opening event details...\n";

    $page->goto(
        ecBaseUrl() . '/civicrm/event/info?id=' . $eventId . '&reset=1'
    );

    $page->locator('h1.page-title')->waitFor();

    $detailResult = $page->locator('h1.page-title')->evaluate(
        '(element) => ({
            text: element.textContent.trim(),
            imageCount: element.querySelectorAll("img").length,
            html: element.innerHTML
        })'
    );

    if ($detailResult['text'] !== $payload) {
        throw new RuntimeException('Event detail title text does not match the payload.');
    }

    if ($detailResult['imageCount'] !== 0) {
        throw new RuntimeException('An actual image element was created in the event detail title.');
    }

    if (stripos($detailResult['html'], '&lt;img') === false) {
        throw new RuntimeException('Event detail title does not appear to be HTML-escaped.');
    }

    echo "PASS: Event detail title is escaped and rendered as text.\n";

    $testPassed = true;

} catch (Throwable $e) {
    fwrite(STDERR, "\nEC-031: FAIL\n");
    fwrite(STDERR, $e->getMessage() . "\n");

} finally {
    $browser->close();
}

if ($testPassed) {
    echo "\n====================================\n";
    echo "EC-031: PASS\n";
    echo "Stored XSS payload was rendered as text on both pages.\n";
    echo "====================================\n";
    exit(0);
}

exit(1);
