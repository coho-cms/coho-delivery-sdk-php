<?php

declare(strict_types=1);

namespace Coho\Tests\Delivery;

use Coho\Delivery\Env;
use Coho\Delivery\PreviewConfig;
use Coho\Delivery\ReleasedConfig;
use PHPUnit\Framework\TestCase;

final class EnvTest extends TestCase
{
    private const TOKEN = 'coho_pt_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    public function testADeliveryUrlReadsReleasedContent(): void
    {
        $config = Env::config([
            'COHO_DELIVERY_URL' => 'https://delivery.test',
            'COHO_DELIVERY_KEY' => 'secret',
            'COHO_PROJECT' => 'p1',
            'COHO_REF' => 'prod',
            'COHO_LOCALE' => 'en-US',
        ]);

        self::assertInstanceOf(ReleasedConfig::class, $config->delivery);
        self::assertSame('https://delivery.test/v1/projects/p1', $config->delivery->baseUrl());
        self::assertSame('secret', $config->delivery->credential());
        self::assertSame(['prod', 'en-US'], [$config->ref, $config->locale]);
    }

    public function testAPreviewTokenReadsAPreview(): void
    {
        $config = Env::config([
            'COHO_PREVIEW_TOKEN' => self::TOKEN,
            'COHO_URL' => 'https://coho.test',
            'COHO_ACCOUNT' => 'acme',
            'COHO_PROJECT' => 'p1',
            'COHO_REF' => 'dev',
            // Set for the other side, and ignored: a preview does not read delivery.
            'COHO_DELIVERY_URL' => 'https://delivery.test',
        ]);

        self::assertInstanceOf(PreviewConfig::class, $config->delivery);
        self::assertSame('https://coho.test/api/v1/accounts/acme/projects/p1/preview', $config->delivery->baseUrl());
        self::assertTrue($config->delivery->isPreview());
        self::assertSame('dev', $config->ref);
        self::assertNull($config->locale);
    }

    public function testATokenAndAKeyTogetherAreRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('not both');
        Env::config(['COHO_PREVIEW_TOKEN' => self::TOKEN, 'COHO_DELIVERY_KEY' => 'secret']);
    }

    public function testWhatIsMissingIsNamedAndAnEmptyValueCountsAsUnset(): void
    {
        try
        {
            Env::config(['COHO_DELIVERY_URL' => 'https://delivery.test', 'COHO_PROJECT' => ' ', 'COHO_REF' => '', 'COHO_PREVIEW_TOKEN' => null]);
            self::fail('A config with no project was made');
        }
        catch (\InvalidArgumentException $error)
        {
            self::assertSame('Coho: COHO_PROJECT, COHO_REF are needed to read released content', $error->getMessage());
        }

        $this->expectExceptionMessage('Coho: COHO_ACCOUNT is needed to read a preview, since COHO_PREVIEW_TOKEN is set');
        Env::config(['COHO_PREVIEW_TOKEN' => self::TOKEN, 'COHO_URL' => 'https://coho.test', 'COHO_PROJECT' => 'p1', 'COHO_REF' => 'dev']);
    }
}
