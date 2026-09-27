<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Agency\Agency;
use App\Domain\Platform\PlatformId;
use App\Domain\PlatformUser\PlatformUser;
use App\Domain\PlatformVideo\PlatformVideo;
use App\Domain\PlatformVideo\PlatformVideoStatus;
use App\Domain\PlatformVideo\PrivacyStatus;
use App\Domain\PlatformVideoUpdateTarget\PlatformVideoUpdateTarget;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscription;
use App\Domain\Talent\Talent;
use App\Domain\Talent\TalentPlatformDisplayId;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class ValueObjectsTest extends TestCase
{
    public function testDomainModelsPreserveConstructorValues(): void
    {
        $detectedAt = new DateTimeImmutable('2026-09-25 12:34:56 UTC');
        $video = new PlatformVideo(
            PlatformId::YouTube,
            'video-id',
            'channel-id',
            '動画タイトル',
            'https://example.com/thumbnail.jpg',
            PlatformVideoStatus::Live,
            PrivacyStatus::Public,
            true,
            $detectedAt,
            null,
            null,
            null,
        );

        self::assertSame('agency-id', (new Agency('agency-id', '事務所名'))->getId());
        self::assertSame('配信者名', (new Talent('talent-id', '配信者名', null))->getName());
        self::assertSame(PlatformId::YouTube, (new TalentPlatformDisplayId('talent-id', 1, PlatformId::YouTube, '@channel'))->getPlatformId());
        self::assertSame('user-id', (new PlatformUser(PlatformId::YouTube, 'user-id', 'talent-id', '@channel', '名前', 'https://example.com/icon.jpg'))->getPlatformUserId());
        self::assertSame('video-id', $video->getVideoId());
        self::assertSame(PlatformVideoStatus::Live, $video->getStatus());
        self::assertSame(PrivacyStatus::Public, $video->getPrivacyStatus());
        self::assertTrue($video->getIsRequirePassPhrase());
        self::assertSame($detectedAt, $video->getPublishedAt());
        self::assertSame($detectedAt, (new PlatformVideoUpdateTarget(PlatformId::YouTube, 'video-id', $detectedAt))->getDetectedAt());
        self::assertNull((new PlatformWebhookSubscription(PlatformId::YouTube, 'channel-id', null))->getExpiresAt());
    }
}
