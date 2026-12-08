<?php declare(strict_types=1);

namespace Silent\Core\ModuleAction;

/**
 * What an action shows in the clients (the CRM) while it runs, or after: data from a fixed
 * vocabulary, never markup or code. The client draws each element in its own style.
 *
 *   public static function ui(): ?Ui
 *   {
 *       return Ui::make()
 *           ->frame(Ui::VIEWER, tone: 'danger', pulse: true)
 *           ->badge(Ui::VIEWER, '● REC {timer} · {info.name}', tone: 'danger')
 *           ->button(Ui::VIEWER, 'Stop', icon: 'stop')
 *           ->badge(Ui::LIST, 'REC', tone: 'danger')
 *           ->notice(Ui::VIEWER, 'Saved {result.name}', tone: 'success', when: 'finished', for: 6);
 *   }
 *
 * Slots (where):  session.viewer (around the screenshot / live view), session.header (under the
 *                 title of the session), sessions.list (the row of the session), step.form (under
 *                 the form that runs steps)
 * Types (what):   frame (a border around the slot: session.viewer only), badge, button (calls the
 *                 action: stop), notice (a line of text), progress (value of max), lock (holds back
 *                 something of the client while it shows: control, the user's mouse and keys)
 * Tones:          primary, danger, warning, success, info, gray
 * When:           running, finished, failed (for: seconds after it ended), always
 * Texts:          {info.<key>}, {result.<key>}, {error}, {label}: filled in by render();
 *                 {timer}: left for the client, which counts from "since"
 */
final class Ui
{
    public const VIEWER = 'session.viewer';
    public const HEADER = 'session.header';
    public const LIST = 'sessions.list';
    public const STEP_FORM = 'step.form';

    public const SLOTS = [self::VIEWER, self::HEADER, self::LIST, self::STEP_FORM];
    public const TYPES = ['frame', 'badge', 'button', 'notice', 'progress', 'lock'];
    /** What a lock holds back in the client: the hands of the user in the browser (the live view's control) */
    public const LOCKS = ['control'];
    public const TONES = ['primary', 'danger', 'warning', 'success', 'info', 'gray'];
    public const WHEN = [ActionStatus::RUNNING, ActionStatus::FINISHED, ActionStatus::FAILED, 'always'];
    public const ICONS = ['stop', 'record', 'play', 'pause', 'check', 'x', 'clock', 'eye', 'bolt', 'warning', 'info', 'pencil', 'copy', 'trash', 'plus', 'download', 'upload', 'refresh'];
    public const CALLS = ['stop'];

    /** @var list<array<string, mixed>> */
    private array $elements = [];

    public static function make(): self
    {
        return new self();
    }

    public function frame(string $slot = self::VIEWER, string $tone = 'primary', bool $pulse = false, string $when = ActionStatus::RUNNING): self
    {
        if ($slot !== self::VIEWER) {
            throw new \InvalidArgumentException('Ui frame: only around ' . self::VIEWER);
        }

        return $this->add(['type' => 'frame', 'slot' => $slot, 'tone' => $tone, 'pulse' => $pulse, 'when' => $when]);
    }

    public function badge(string $slot, string $text, string $tone = 'gray', ?string $icon = null, string $when = ActionStatus::RUNNING, ?int $for = null): self
    {
        return $this->add(['type' => 'badge', 'slot' => $slot, 'text' => $text, 'tone' => $tone, 'icon' => $icon, 'when' => $when, 'for' => $for]);
    }

    /** A button that calls the action: stop (CALLS) */
    public function button(string $slot, string $label, string $calls = 'stop', string $tone = 'gray', ?string $icon = null, string $when = ActionStatus::RUNNING): self
    {
        if (!in_array($calls, self::CALLS, true)) {
            throw new \InvalidArgumentException(sprintf('Ui button: calls one of %s, not "%s"', implode(', ', self::CALLS), $calls));
        }

        return $this->add(['type' => 'button', 'slot' => $slot, 'label' => $label, 'calls' => $calls, 'tone' => $tone, 'icon' => $icon, 'when' => $when]);
    }

    public function notice(string $slot, string $text, string $tone = 'info', string $when = ActionStatus::FINISHED, ?int $for = 10, ?string $icon = null): self
    {
        return $this->add(['type' => 'notice', 'slot' => $slot, 'text' => $text, 'tone' => $tone, 'icon' => $icon, 'when' => $when, 'for' => $for]);
    }

    /** Holds back something of the client (LOCKS) while it shows: the user's own input while a replay runs */
    public function lock(string $what = 'control', string $reason = '', string $when = ActionStatus::RUNNING): self
    {
        if (!in_array($what, self::LOCKS, true)) {
            throw new \InvalidArgumentException(sprintf('Ui lock: one of %s, not "%s"', implode(', ', self::LOCKS), $what));
        }

        return $this->add(['type' => 'lock', 'slot' => self::VIEWER, 'target' => $what, 'text' => $reason, 'tone' => 'gray', 'when' => $when]);
    }

    /** $value and $max: numbers or texts like "{info.done}" */
    public function progress(string $slot, string $value, string $max = '100', ?string $label = null, string $tone = 'primary', string $when = ActionStatus::RUNNING): self
    {
        return $this->add(['type' => 'progress', 'slot' => $slot, 'value' => $value, 'max' => $max, 'label' => $label, 'tone' => $tone, 'when' => $when]);
    }

    /** @return list<array<string, mixed>> as declared */
    public function elements(): array
    {
        return $this->elements;
    }

    /**
     * The elements to show now, texts filled in: those of the state of $status (null: it never ran),
     * "always" ones, finished / failed ones within their "for" seconds
     *
     * @return list<array<string, mixed>>
     */
    public function render(ActionDefinition $action, ?ActionStatus $status, ?int $now = null): array
    {
        $now ??= time();
        $shown = [];
        foreach ($this->elements as $element) {
            $when = $element['when'];
            if ($when !== 'always') {
                if ($status === null || $status->state !== $when) {
                    continue;
                }
                $for = $element['for'] ?? null;
                if ($when !== ActionStatus::RUNNING && $for !== null && $now - (int) $status->endedAt > $for) {
                    continue;
                }
            }
            foreach (['text', 'label', 'value', 'max'] as $key) {
                if (isset($element[$key]) && is_string($element[$key])) {
                    $element[$key] = self::fill($element[$key], $action, $status);
                }
            }
            $element['action'] = $action->name;
            $element['since'] = $status?->since;
            $element['endedAt'] = $status?->endedAt;
            unset($element['when'], $element['for']);
            $shown[] = array_filter($element, static fn (mixed $v): bool => $v !== null);
        }

        return $shown;
    }

    /** @param array<string, mixed> $element */
    private function add(array $element): self
    {
        $slot = $element['slot'];
        if (!in_array($slot, self::SLOTS, true)) {
            throw new \InvalidArgumentException(sprintf('Ui: no slot "%s" (%s)', $slot, implode(', ', self::SLOTS)));
        }
        if (!in_array($element['tone'], self::TONES, true)) {
            throw new \InvalidArgumentException(sprintf('Ui: no tone "%s" (%s)', $element['tone'], implode(', ', self::TONES)));
        }
        if (!in_array($element['when'], self::WHEN, true)) {
            throw new \InvalidArgumentException(sprintf('Ui: no "when" %s (%s)', $element['when'], implode(', ', self::WHEN)));
        }
        if (($element['icon'] ?? null) !== null && !in_array($element['icon'], self::ICONS, true)) {
            throw new \InvalidArgumentException(sprintf('Ui: no icon "%s" (%s)', $element['icon'], implode(', ', self::ICONS)));
        }
        $this->elements[] = $element;

        return $this;
    }

    private static function fill(string $text, ActionDefinition $action, ?ActionStatus $status): string
    {
        $result = ActionResult::export($status?->result);

        return (string) preg_replace_callback('/\{(info|result)\.([\w.]+)\}|\{(error|label)\}/', static function (array $m) use ($action, $status, $result): string {
            if (($m[3] ?? '') === 'error') {
                return (string) $status?->error;
            }
            if (($m[3] ?? '') === 'label') {
                return $action->label;
            }
            $value = $m[1] === 'info' ? ($status?->info ?? []) : $result;
            foreach (explode('.', $m[2]) as $key) {
                $value = is_array($value) ? ($value[$key] ?? null) : null;
            }

            return is_scalar($value) ? (string) $value : '';
        }, $text);
    }
}
