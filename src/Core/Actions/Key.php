<?php declare(strict_types=1);

namespace Silent\Core\Actions;

/** Keys that type no character, as WebDriver codes them (a character is a key of its own: 'a', ' ') */
enum Key: string
{
    case NULL = "\u{E000}";
    case CANCEL = "\u{E001}";
    case HELP = "\u{E002}";
    case BACKSPACE = "\u{E003}";
    case TAB = "\u{E004}";
    case CLEAR = "\u{E005}";
    case RETURN = "\u{E006}";
    case ENTER = "\u{E007}";
    case SHIFT = "\u{E008}";
    case CONTROL = "\u{E009}";
    case ALT = "\u{E00A}";
    case PAUSE = "\u{E00B}";
    case ESCAPE = "\u{E00C}";
    case SPACE = "\u{E00D}";
    case PAGE_UP = "\u{E00E}";
    case PAGE_DOWN = "\u{E00F}";
    case END = "\u{E010}";
    case HOME = "\u{E011}";
    case LEFT = "\u{E012}";
    case UP = "\u{E013}";
    case RIGHT = "\u{E014}";
    case DOWN = "\u{E015}";
    case INSERT = "\u{E016}";
    case DELETE = "\u{E017}";
    case SEMICOLON = "\u{E018}";
    case EQUALS = "\u{E019}";
    case NUMPAD0 = "\u{E01A}";
    case NUMPAD1 = "\u{E01B}";
    case NUMPAD2 = "\u{E01C}";
    case NUMPAD3 = "\u{E01D}";
    case NUMPAD4 = "\u{E01E}";
    case NUMPAD5 = "\u{E01F}";
    case NUMPAD6 = "\u{E020}";
    case NUMPAD7 = "\u{E021}";
    case NUMPAD8 = "\u{E022}";
    case NUMPAD9 = "\u{E023}";
    case MULTIPLY = "\u{E024}";
    case ADD = "\u{E025}";
    case SEPARATOR = "\u{E026}";
    case SUBTRACT = "\u{E027}";
    case DECIMAL = "\u{E028}";
    case DIVIDE = "\u{E029}";
    case F1 = "\u{E031}";
    case F2 = "\u{E032}";
    case F3 = "\u{E033}";
    case F4 = "\u{E034}";
    case F5 = "\u{E035}";
    case F6 = "\u{E036}";
    case F7 = "\u{E037}";
    case F8 = "\u{E038}";
    case F9 = "\u{E039}";
    case F10 = "\u{E03A}";
    case F11 = "\u{E03B}";
    case F12 = "\u{E03C}";
    case META = "\u{E03D}";
    case ZENKAKU_HANKAKU = "\u{E040}";
    case RIGHT_SHIFT = "\u{E050}";
    case RIGHT_CONTROL = "\u{E051}";
    case RIGHT_ALT = "\u{E052}";
    case RIGHT_META = "\u{E053}";
    case NUMPAD_PAGE_UP = "\u{E054}";
    case NUMPAD_PAGE_DOWN = "\u{E055}";
    case NUMPAD_END = "\u{E056}";
    case NUMPAD_HOME = "\u{E057}";
    case NUMPAD_LEFT = "\u{E058}";
    case NUMPAD_UP = "\u{E059}";
    case NUMPAD_RIGHT = "\u{E05A}";
    case NUMPAD_DOWN = "\u{E05B}";
    case NUMPAD_INSERT = "\u{E05C}";
    case NUMPAD_DELETE = "\u{E05D}";

    private const ALIASES = [
        'ARROWLEFT' => 'LEFT', 'ARROWUP' => 'UP', 'ARROWRIGHT' => 'RIGHT', 'ARROWDOWN' => 'DOWN',
        'ESC' => 'ESCAPE', 'CTRL' => 'CONTROL', 'CMD' => 'META', 'COMMAND' => 'META', 'OPTION' => 'ALT',
        'DEL' => 'DELETE', 'INS' => 'INSERT', 'PGUP' => 'PAGE_UP', 'PGDN' => 'PAGE_DOWN',
        'SHIFTRIGHT' => 'RIGHT_SHIFT', 'CONTROLRIGHT' => 'RIGHT_CONTROL', 'ALTRIGHT' => 'RIGHT_ALT', 'METARIGHT' => 'RIGHT_META',
        'NUMPADENTER' => 'ENTER',
    ];

    /**
     * A key by its name: "Enter", "ArrowLeft", "page_up", "Ctrl", "F5" (case, "-", "_" and spaces
     * ignored; also the names of KeyboardEvent.key). Null for an unknown name.
     */
    public static function fromName(string $name): ?self
    {
        $normalized = strtoupper((string) preg_replace('/[\s_-]+/', '', $name));
        if ($normalized === '') {
            return null;
        }
        $normalized = self::ALIASES[$normalized] ?? $normalized;
        foreach (self::cases() as $case) {
            if (str_replace('_', '', $case->name) === str_replace('_', '', $normalized)) {
                return $case;
            }
        }

        return null;
    }
}
