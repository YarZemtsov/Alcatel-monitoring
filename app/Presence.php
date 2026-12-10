<?php
declare(strict_types=1);

final class ConferencePresence
{
    private JsonStore $store;

    public function __construct(string $file)
    {
        $this->store = new JsonStore($file);
    }

    // Вызывать только при полном свежем ответе, под общей блокировкой монитора.
    public function update(array $rooms, int $at): array
    {
        $this->store->update(function (array $previous) use (&$rooms, $at): array {
            $next = [];

            foreach ($rooms as &$room) {
                if (
                    !isset($room['index'], $room['code'], $room['participants'])
                    || !is_array($room['participants'])
                ) {
                    throw new RuntimeException('Неполный снимок конференций.');
                }

                foreach ($room['participants'] as &$p) {
                    if (!isset($p['number'])) {
                        throw new RuntimeException('Не указан телефон.');
                    }

                    $key = hash(
                        'sha256',
                        json_encode(
                            [(string)$room['index'], (string)$room['code'], (string)$p['number']],
                            JSON_THROW_ON_ERROR
                        )
                    );

                    $old = $previous[$key] ?? null;
                    if (
                        $old !== null
                        && (
                            !is_array($old)
                            || !isset($old['firstSeenAt'], $old['lastSeenAt'])
                            || !is_int($old['firstSeenAt'])
                            || !is_int($old['lastSeenAt'])
                        )
                    ) {
                        throw new RuntimeException('Повреждён файл присутствия.');
                    }

                    $first = $old === null ? $at : $old['firstSeenAt'];
                    $p['firstSeenAt'] = $first;
                    $p['lastSeenAt'] = $at;
                    $next[$key] = ['firstSeenAt' => $first, 'lastSeenAt' => $at];
                }
                unset($p);
            }
            unset($room);

            return $next;
        });

        return $rooms;
    }
}