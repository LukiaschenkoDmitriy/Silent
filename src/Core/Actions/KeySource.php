<?php declare(strict_types=1);

namespace Silent\Core\Actions;

/** A keyboard: a key is a character, or one of Key for the keys that type none */
final class KeySource extends InputSource
{
    public function sourceType(): string
    {
        return 'key';
    }

    public function down(Key|string $key): self
    {
        return $this->add(['type' => 'keyDown', 'value' => self::value($key)]);
    }

    public function up(Key|string $key): self
    {
        return $this->add(['type' => 'keyUp', 'value' => self::value($key)]);
    }

    /**
     * Presses keys together and releases them in reverse: press(Key::ENTER),
     * press(Key::CONTROL, 'a') for Ctrl+A
     */
    public function press(Key|string ...$keys): self
    {
        foreach ($keys as $key) {
            $this->down($key);
        }
        foreach (array_reverse($keys) as $key) {
            $this->up($key);
        }

        return $this;
    }

    /** Types a text, character by character; $delay ms between characters */
    public function type(string $text, int $delay = 0): self
    {
        foreach (mb_str_split($text) as $i => $char) {
            if ($i > 0 && $delay > 0) {
                $this->pause($delay);
            }
            $this->press($char);
        }

        return $this;
    }

    private static function value(Key|string $key): string
    {
        if ($key instanceof Key) {
            return $key->value;
        }
        if (mb_strlen($key) !== 1) {
            throw new \InvalidArgumentException("A key is one character or a Key, not \"$key\" (Key::fromName() reads names)");
        }

        return $key;
    }
}
