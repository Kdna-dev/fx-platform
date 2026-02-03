<?php
declare(strict_types=1);

namespace Src\WebSocket;

class Frame
{
    public static function encode(string $payload): string
    {
        $len = strlen($payload);
        if ($len <= 125) {
            return pack('CC', 129, $len) . $payload;
        } elseif ($len <= 65535) {
            return pack('CCn', 129, 126, $len) . $payload;
        } else {
            return pack('CCNN', 129, 127, 0, $len) . $payload;
        }
    }

    public static function decode(string $data): string 
    {
        $len = ord($data[1]) & 127;
        if ($len === 126) {
            $masks = substr($data, 4, 4);
            $payload = substr($data, 8);
        } elseif ($len === 127) {
            $masks = substr($data, 10, 4);
            $payload = substr($data, 14);
        } else {
            $masks = substr($data, 2, 4);
            $payload = substr($data, 6);
        }

        $text = '';
        for ($i = 0; $i < strlen($payload); ++$i) {
            $text .= $payload[$i] ^ $masks[$i % 4];
        }
        return $text;
    }
}