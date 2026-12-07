<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/dedge-sync.php';

function dedge_test_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$calls = 0;
$disabledResult = maxone_dedge_sync_when_enabled(
    ['sync_enabled' => false],
    static function () use (&$calls): array {
        $calls++;
        return ['status' => 'success'];
    }
);
dedge_test_assert($disabledResult['status'] === 'disabled', 'Disabled sync should return without running the operation.');
dedge_test_assert($calls === 0, 'Disabled sync must not invoke its operation.');
dedge_test_assert(
    maxone_dedge_sync(['sync_enabled' => false], 'invalid', '', ['unprocessed' => true])['status'] === 'disabled',
    'Disabled sync must short-circuit before validating or processing an event.'
);

$enabledResult = maxone_dedge_sync_when_enabled(
    ['sync_enabled' => true],
    static function () use (&$calls): array {
        $calls++;
        return ['status' => 'ready'];
    }
);
dedge_test_assert($enabledResult['status'] === 'ready', 'Enabled sync should invoke its operation.');
dedge_test_assert($calls === 1, 'Enabled sync should invoke its operation exactly once.');

try {
    maxone_dedge_sync(['sync_enabled' => true], 'outbound', 'inventory', []);
} catch (DedgeSyncAdapterUnavailableException $e) {
    dedge_test_assert(
        strpos($e->getMessage(), 'tidak dikirim') !== false,
        'The unimplemented adapter must explicitly confirm that no request was sent.'
    );
    echo "D-EDGE sync gate tests passed." . PHP_EOL;
    exit(0);
}

throw new RuntimeException('An enabled D-EDGE sync must explicitly report its missing adapter.');
