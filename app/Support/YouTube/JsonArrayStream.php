<?php

namespace App\Support\YouTube;

/**
 * liveChatMessages.streamList answers with one JSON array that grows while the
 * connection is open: `[{…page…}` then `,{…page…}` and so on. This picks out
 * each complete top-level object as its text arrives.
 */
class JsonArrayStream
{
    private string $buffer = '';

    private int $depth = 0;

    private bool $inString = false;

    private bool $escaped = false;

    private int $objectStart = -1;

    private int $scanned = 0;

    /**
     * @return list<array<string, mixed>> the objects this chunk completed
     */
    public function push(string $chunk): array
    {
        $this->buffer .= $chunk;
        $done = [];
        $length = strlen($this->buffer);

        for ($i = $this->scanned; $i < $length; $i++) {
            $char = $this->buffer[$i];

            if ($this->inString) {
                if ($this->escaped) {
                    $this->escaped = false;
                } elseif ($char === '\\') {
                    $this->escaped = true;
                } elseif ($char === '"') {
                    $this->inString = false;
                }

                continue;
            }

            if ($char === '"') {
                $this->inString = true;
            } elseif ($char === '{' || $char === '[') {
                if ($char === '{' && $this->depth === 1) {
                    $this->objectStart = $i;
                }
                $this->depth++;
            } elseif ($char === '}' || $char === ']') {
                $this->depth--;

                if ($char === '}' && $this->depth === 1 && $this->objectStart >= 0) {
                    $object = json_decode(substr($this->buffer, $this->objectStart, $i - $this->objectStart + 1), true);
                    if (is_array($object)) {
                        $done[] = $object;
                    }
                    $this->objectStart = -1;
                }
            }
        }

        // Keep only an unfinished object, so the buffer doesn't grow for the life of the connection.
        $this->buffer = $this->objectStart >= 0 ? substr($this->buffer, $this->objectStart) : '';
        $this->objectStart = $this->objectStart >= 0 ? 0 : -1;
        $this->scanned = strlen($this->buffer);

        return $done;
    }
}
