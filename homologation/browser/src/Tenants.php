<?php
declare(strict_types=1);

namespace Fixture;

use GouveaTech\DesignSystem\TenantTheme;

/** Two independent synthetic tenants. */
final class Tenants
{
    /** @return array<string, TenantTheme> */
    public static function all(): array
    {
        return [
            'alpha' => TenantTheme::create('alpha', null, ['--gt-radius-md' => '1rem'], [
                '--gt-color-action-bg' => '#0b5a3c', '--gt-color-action-bg-hover' => '#094a31', '--gt-color-action-bg-active' => '#073b27',
            ], [
                '--gt-color-action-bg' => '#7be0b0', '--gt-color-action-bg-hover' => '#a1ebc8', '--gt-color-action-bg-active' => '#c3f3dc',
            ]),
            'beta' => TenantTheme::create('beta', null, ['--gt-radius-md' => '0.25rem'], [
                '--gt-color-action-bg' => '#5b2a86', '--gt-color-action-bg-hover' => '#4a226e', '--gt-color-action-bg-active' => '#3b1a58',
            ], [
                '--gt-color-action-bg' => '#d6b3ff', '--gt-color-action-bg-hover' => '#e3ccff', '--gt-color-action-bg-active' => '#efe0ff',
            ]),
        ];
    }
}
