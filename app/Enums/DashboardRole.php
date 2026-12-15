<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Roles for the team dashboard (dashboard.ozmedianet.com), mapped to the SOP (Bab 2).
 * They never open the admin or studio panel (see User::isStaff()). A user may
 * hold several. `dev` (AdminRole) also gets every permission here.
 */
enum DashboardRole: string implements HasLabel
{
    case Management = 'management';
    case DigitalHead = 'digital_head';
    case ContentStrategist = 'content_strategist';
    case DigitalAnalyst = 'digital_analyst';
    case Creator = 'creator';
    case Designer = 'designer';

    /** Only company mailboxes may sign in to the dashboard. */
    public const EMAIL_DOMAIN = 'ozmedianet.com';

    public function getLabel(): string
    {
        return match ($this) {
            self::Management => 'Management',
            self::DigitalHead => 'Digital & Content Manager',
            self::ContentStrategist => 'Content Strategist / Social Media Specialist',
            self::DigitalAnalyst => 'Digital Analyst & Admin',
            self::Creator => 'Video Creator / Editor',
            self::Designer => 'Graphic Designer',
        };
    }

    public static function allowsEmail(?string $email): bool
    {
        return str_ends_with(strtolower((string) $email), '@'.self::EMAIL_DOMAIN);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Creators and designers get only ViewAny and see just the items they are PIC of.
     * Monthly reports: the analyst and Head write them, the Head submits, management approves.
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Management => [
                'ViewAny:ContentItem', 'ViewAll:ContentItem', ContentType::Sensitif->permission(),
                'ViewAny:MonthlyReport', 'Approve:MonthlyReport',
            ],
            self::DigitalHead => [
                'ViewAny:ContentItem', 'ViewAll:ContentItem', 'Create:ContentItem', 'Update:ContentItem', 'Delete:ContentItem', 'QC:ContentItem',
                ContentType::Rutin->permission(), ContentType::Komersial->permission(), ContentType::Event->permission(),
                'Manage:DashboardUser', 'Manage:Target',
                'ViewAny:MonthlyReport', 'Update:MonthlyReport', 'Submit:MonthlyReport', 'Manage:PlatformMetric',
            ],
            // QC is the Content Strategist's (SOP 7-2, RACI A/R); the Head oversees quality and covers it.
            self::ContentStrategist => ['ViewAny:ContentItem', 'ViewAll:ContentItem', 'Create:ContentItem', 'Update:ContentItem', 'QC:ContentItem', 'ViewAny:MonthlyReport'],
            self::DigitalAnalyst => ['ViewAny:ContentItem', 'ViewAll:ContentItem', 'ViewAny:MonthlyReport', 'Update:MonthlyReport', 'Manage:PlatformMetric'],
            self::Creator, self::Designer => ['ViewAny:ContentItem'],
        };
    }

    /**
     * @return list<string>
     */
    public static function allPermissions(): array
    {
        $permissions = array_merge(
            array_keys(self::approvalPermissions()),
            ...array_map(fn (self $role): array => $role->permissions(), self::cases()),
        );

        return array_values(array_unique($permissions));
    }

    /**
     * Approval permissions, which the Head can also hand to one person directly (delegation, SOP Bab 5-1).
     *
     * @return array<string, string>
     */
    public static function approvalPermissions(): array
    {
        return collect(ContentType::cases())
            ->mapWithKeys(fn (ContentType $type): array => [$type->permission() => 'Setujui '.$type->getLabel()])
            ->all();
    }
}
