<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Throwable;

final class LogReader
{
    private const MAX_BYTES = 256 * 1024;

    public static function tail(int $limit = 80, ?string $path = null): array
    {
        $path ??= storage_path('logs/laravel.log');
        if (! is_file($path) || ! is_readable($path)) {
            return [];
        }

        $size = filesize($path);
        $handle = fopen($path, 'rb');
        if ($size > self::MAX_BYTES) {
            fseek($handle, -self::MAX_BYTES, SEEK_END);
        }
        $content = (string) stream_get_contents($handle);
        fclose($handle);

        preg_match_all(
            '/^\[(\d{4}-\d{2}-\d{2}[ T][\d:.]+(?:[+-]\d{2}:?\d{2})?)\] \w+\.(\w+): (.*?)(?=^\[\d{4}-\d{2}-\d{2}[ T]|\z)/ms',
            $content,
            $matches,
            PREG_SET_ORDER,
        );

        $entries = [];
        foreach (array_slice($matches, -$limit) as $match) {
            $body = trim($match[3]);
            $firstLine = strtok($body, "\n");

            $context = '';
            if (preg_match('/^(.*?)\s(\{.*\}|\[\])\s*(\[\])?$/s', $firstLine, $parts)) {
                $firstLine = $parts[1];
                $context = $parts[2] === '[]' ? '' : $parts[2];
            }
            try {
                $time = Carbon::parse($match[1], config('app.timezone'))->timezone('America/Sao_Paulo')->format('d/m H:i:s');
            } catch (Throwable) {
                $time = $match[1];
            }
            $entries[] = [
                'em' => $time,
                'nivel' => strtolower($match[2]),
                'mensagem' => mb_strimwidth($firstLine, 0, 300, '…'),
                'contexto' => mb_strimwidth($context, 0, 400, '…'),
            ];
        }

        return array_reverse($entries);
    }
}
