<?php declare(strict_types=1);

namespace Silent\Core\Module;

/**
 * What a module shows on the dashboard of the clients (the CRM): cards of a fixed vocabulary, data,
 * never markup. Asked each time the dashboard is (keep it cheap: a file read, no network).
 *
 *   public static function dashboard(): ?Dashboard
 *   {
 *       return Dashboard::make()
 *           ->stat('Bot', 'Runs', description: '@my_bot', tone: 'success', icon: 'check');
 *   }
 *
 * A stat:  a label, a value (short), a line under it, a tone (Ui::TONES), an icon (Ui::ICONS)
 */
final class Dashboard
{
    public const TONES = \Silent\Core\ModuleAction\Ui::TONES;
    public const ICONS = \Silent\Core\ModuleAction\Ui::ICONS;

    /** @var list<array{type: string, label: string, value: string, description: ?string, tone: string, icon: ?string}> */
    private array $cards = [];

    public static function make(): self
    {
        return new self();
    }

    public function stat(string $label, string $value, ?string $description = null, string $tone = 'gray', ?string $icon = null): self
    {
        if (!in_array($tone, self::TONES, true)) {
            throw new \InvalidArgumentException(sprintf('Dashboard: no tone "%s" (%s)', $tone, implode(', ', self::TONES)));
        }
        if ($icon !== null && !in_array($icon, self::ICONS, true)) {
            throw new \InvalidArgumentException(sprintf('Dashboard: no icon "%s" (%s)', $icon, implode(', ', self::ICONS)));
        }
        $this->cards[] = ['type' => 'stat', 'label' => $label, 'value' => $value, 'description' => $description, 'tone' => $tone, 'icon' => $icon];

        return $this;
    }

    /** @return list<array{type: string, label: string, value: string, description: ?string, tone: string, icon: ?string}> */
    public function cards(): array
    {
        return $this->cards;
    }
}
