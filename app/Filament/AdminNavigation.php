<?php

namespace App\Filament;

use App\Cms\Locales;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Navigation\NavigationManager;

/**
 * Группы меню админки. Раздел может указать группу ядра на любом языке CMS ("Content", "Контент"),
 * а в меню она всегда одна и на языке сайта.
 */
class AdminNavigation extends NavigationManager
{
    protected const GROUPS = ['content', 'site', 'system'];

    /** @return array<string, NavigationGroup> группы ядра в порядке показа */
    public static function groups(): array
    {
        $groups = [];

        foreach (self::GROUPS as $group) {
            $groups[$group] = NavigationGroup::make()->label(fn () => __("admin.groups.{$group}"));
        }

        return $groups;
    }

    public function getNavigationItems(): array
    {
        $keys = [];

        foreach (self::GROUPS as $group) {
            foreach (array_keys(app(Locales::class)->all()) as $locale) {
                $keys[__("admin.groups.{$group}", locale: $locale)] = $group;
            }
        }

        return array_map(function (NavigationItem $item) use ($keys): NavigationItem {
            $group = $item->getGroup();

            return is_string($group) && isset($keys[$group]) ? (clone $item)->group($keys[$group]) : $item;
        }, parent::getNavigationItems());
    }
}
