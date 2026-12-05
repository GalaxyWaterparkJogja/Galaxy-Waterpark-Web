<?php

namespace App\Enums;

enum PublicCacheTag: string
{
    case Profile = 'public-profile';
    case Tickets = 'public-tickets';
    case Schedule = 'public-schedule';
    case Partners = 'public-partners';
    case Promotions = 'public-promotions';
    case Events = 'public-events';
    case Reviews = 'public-reviews';
    case Catalogs = 'public-catalogs';
    case Gallery = 'public-gallery';

    /**
     * @return list<string>
     */
    public static function allValues(): array
    {
        return array_map(
            static fn (self $tag): string => $tag->value,
            self::cases(),
        );
    }

    public static function forPromoEventType(?string $type): ?self
    {
        return match ($type) {
            'promo' => self::Promotions,
            'event' => self::Events,
            'sponsor' => self::Partners,
            default => null,
        };
    }
}
