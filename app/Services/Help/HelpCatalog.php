<?php

declare(strict_types=1);

namespace App\Services\Help;

/**
 * The help pages of config/help.php, normalised: every action's
 * `permission` becomes a list (empty = every signed-in user), and its
 * `steps` a list of strings (the how-to shown when the line is opened).
 *
 * @phpstan-type HelpAction array{text: string, steps: list<string>, result: string|null, permissions: list<string>, company_wide: bool}
 * @phpstan-type HelpPage array{key: string, title: string, route: string|null, intro: string, actions: list<HelpAction>}
 */
final readonly class HelpCatalog
{
    /** @var array<string, HelpPage> */
    private array $pages;

    /** @param array{pages?: array<string, array<string, mixed>>} $config */
    public function __construct(array $config)
    {
        $pages = [];
        foreach ($config['pages'] ?? [] as $key => $page) {
            $actions = [];
            foreach ((array) ($page['actions'] ?? []) as $action) {
                $permission = $action['permission'] ?? [];
                $actions[] = [
                    'text' => (string) $action['text'],
                    'steps' => array_values(array_map('strval', (array) ($action['steps'] ?? []))),
                    'result' => isset($action['result']) ? (string) $action['result'] : null,
                    'permissions' => array_values(array_map('strval', (array) $permission)),
                    'company_wide' => (bool) ($action['company_wide'] ?? false),
                ];
            }

            $pages[(string) $key] = [
                'key' => (string) $key,
                'title' => (string) ($page['title'] ?? $key),
                'route' => isset($page['route']) ? (string) $page['route'] : null,
                'intro' => (string) ($page['intro'] ?? ''),
                'actions' => $actions,
            ];
        }

        $this->pages = $pages;
    }

    public function has(string $key): bool
    {
        return isset($this->pages[$key]);
    }

    /** @return HelpPage|null */
    public function page(string $key): ?array
    {
        return $this->pages[$key] ?? null;
    }

    /** @return list<HelpPage> in config order */
    public function pages(): array
    {
        return array_values($this->pages);
    }

    /** @return list<string> every permission any action names (for the catalog check) */
    public function permissionsUsed(): array
    {
        $used = [];
        foreach ($this->pages as $page) {
            foreach ($page['actions'] as $action) {
                $used = [...$used, ...$action['permissions']];
            }
        }

        return array_values(array_unique($used));
    }
}
