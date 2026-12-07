<?php
declare(strict_types=1);

class DedgeSyncAdapterUnavailableException extends RuntimeException
{
}

function maxone_dedge_sync_when_enabled(array $channelConfig, callable $syncOperation): array
{
    if (($channelConfig['sync_enabled'] ?? false) !== true) {
        return ['status' => 'disabled'];
    }

    $result = $syncOperation($channelConfig);
    if (!is_array($result)) {
        throw new UnexpectedValueException('Operasi sinkronisasi D-EDGE harus mengembalikan array hasil.');
    }
    return $result;
}

function maxone_dedge_sync(array $channelConfig, string $direction, string $event, array $payload = []): array
{
    return maxone_dedge_sync_when_enabled(
        $channelConfig,
        static function (array $enabledConfig) use ($direction, $event, $payload): array {
            if (!in_array($direction, ['inbound', 'outbound'], true)) {
                throw new InvalidArgumentException('Arah sinkronisasi D-EDGE tidak valid.');
            }
            if ($event === '') {
                throw new InvalidArgumentException('Jenis event sinkronisasi D-EDGE wajib diisi.');
            }

            throw new DedgeSyncAdapterUnavailableException(
                'Adapter D-EDGE belum tersedia; permintaan sinkronisasi tidak dikirim.'
            );
        }
    );
}
