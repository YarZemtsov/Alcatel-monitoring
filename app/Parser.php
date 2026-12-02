<?php
declare(strict_types=1);

final class CfnstatParser
{
    /** @return array<int, array<string, mixed>> */
    public static function parse(string $output): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", $output);
        $text = preg_replace('/\x1B\[[0-?]*[ -\/]*[@-~]/', '', $text) ?? $text;

        $count = preg_match_all(
            '/Conference\s+Index\s+number\s*:\s*(\d+)(.*?)(?=Conference\s+Index\s+number\s*:|\z)/is',
            $text,
            $blocks,
            PREG_SET_ORDER
        );
        if ($count === false || $count === 0) {
            throw new RuntimeException('В ответе cfnstat не найдены конференции.');
        }

        $result = [];
        foreach ($blocks as $block) {
            $index = (int) $block[1];
            $body = $block[2];
            $rowOk = preg_match(
                '/^\s*\|\s*-?\d+\s*\|\s*-?\d+\s*\|\s*-?\d+\s*\|\s*-?\d+\s*\|\s*-?\d+\s*\|\s*(-?\d+)\s*\|\s*$/m',
                $body,
                $row
            );
            if ($rowOk !== 1) {
                throw new RuntimeException("Не найден code конференции с индексом {$index}.");
            }
            $code = $row[1];
            if ($code === '-1') {
                continue;
            }

            $found = preg_match_all('/\bdirectory\s+number\s+([0-9+*#]+)/i', $body, $numbers);
            if ($found === false) {
                throw new RuntimeException("Не удалось прочитать участников конференции {$index}.");
            }
            $participants = [];
            foreach ($numbers[1] as $number) {
                $participants[] = ['number' => $number];
            }
            $result[] = [
                'id' => (string) $index,
                'index' => $index,
                'code' => $code,
                'participantsCount' => count($participants),
                'participants' => $participants,
            ];
        }
        return $result;
    }
}
