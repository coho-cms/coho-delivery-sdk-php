<?php

declare(strict_types=1);

namespace Coho\Tests\Delivery;

use Coho\Delivery\WebhookException;
use Coho\Delivery\Webhooks;
use Coho\Tests\Support\Replay;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WebhooksTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private static function signatures(): array
    {
        return json_decode((string) file_get_contents(Replay::spec('webhooks/signatures.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed>
     */
    private static function named(string $name): array
    {
        foreach (self::signatures()['cases'] as $case)
        {
            if ($case['name'] === $name)
            {
                return $case;
            }
        }
        self::fail("The spec has no case {$name}");
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function cases(): iterable
    {
        foreach (self::signatures()['cases'] as $case)
        {
            yield $case['name'] => [$case];
        }
    }

    /* THE SPEC'S CASES */
    /* THE SPEC'S CASES */
    /* THE SPEC'S CASES */

    /**
     * @param array<string, mixed> $case
     */
    #[DataProvider('cases')]
    public function testTheSpecsCases(array $case): void
    {
        $verify = static fn (): array => Webhooks::verify($case['body'], $case['headers'], $case['secret'], $case['now'], self::signatures()['toleranceSeconds']);
        if ($case['valid'])
        {
            self::assertSame(json_decode($case['body'], true), $verify());
            return;
        }
        try
        {
            $verify();
            self::fail('The request was accepted');
        }
        catch (WebhookException $refused)
        {
            self::assertSame($case['reason'], $refused->reason);
        }
    }

    /* THE EVENT */
    /* THE EVENT */
    /* THE EVENT */

    public function testAnAcceptedRequestAnswersItsEvent(): void
    {
        $case = self::named('coho-event');
        $event = Webhooks::verify($case['body'], $case['headers'], $case['secret'], $case['now']);

        self::assertSame($case['headers']['webhook-id'], $event['id']);
        self::assertSame('environment.promoted', $event['type']);
        self::assertSame('2026-11-02T14:03:11.204Z', $event['created_at']);
        self::assertSame(['id' => '4f6c0b9e-2a51-4d7e-9f0a-6b1c2d3e4f50', 'name' => 'Café Zürich — site'], $event['project']);
        self::assertSame('person', $event['actor']['kind']);
        self::assertSame('prod', $event['data']['environment']);
    }

    /* SECRETS */
    /* SECRETS */
    /* SECRETS */

    public function testAListOfSecretsAcceptsARequestSignedWithAnyOneOfThem(): void
    {
        $case = self::named('coho-event');
        $previous = self::named('wrong-secret')['secret'];
        foreach ([[$previous, $case['secret']], [$case['secret'], $previous]] as $secrets)
        {
            self::assertSame($case['headers']['webhook-id'], Webhooks::verify($case['body'], $case['headers'], $secrets, $case['now'])['id']);
        }
        try
        {
            Webhooks::verify($case['body'], $case['headers'], [$previous], $case['now']);
            self::fail('The request was accepted');
        }
        catch (WebhookException $refused)
        {
            self::assertSame('signature', $refused->reason);
        }
    }

    public function testASecretThatIsNotAWebhookSecretIsTheReceiversMistake(): void
    {
        $case = self::named('coho-event');
        foreach ([substr($case['secret'], strlen('whsec_')), 'whsec_not base64', []] as $secret)
        {
            try
            {
                Webhooks::verify($case['body'], $case['headers'], $secret, $case['now']);
                self::fail('The secret was taken');
            }
            catch (\InvalidArgumentException $error)
            {
                self::assertStringStartsWith('Coho: ', $error->getMessage());
            }
        }
    }

    /* HEADERS */
    /* HEADERS */
    /* HEADERS */

    public function testHeaderNamesAreMatchedWhateverTheirCaseAndValuesMayBeLists(): void
    {
        $case = self::named('coho-event');
        $shouted = [];
        $listed = [];
        foreach ($case['headers'] as $name => $value)
        {
            $shouted[strtoupper($name)] = $value;
            // As Symfony's and Laravel's `$request->headers->all()` gives them.
            $listed[ucwords($name, '-')] = [$value];
        }
        foreach ([$shouted, $listed] as $headers)
        {
            self::assertSame($case['headers']['webhook-id'], Webhooks::verify($case['body'], $headers, $case['secret'], $case['now'])['id']);
        }
    }

    public function testAnEmptyHeaderIsAMissingOneAndTheRefusalNamesIt(): void
    {
        $case = self::named('coho-event');
        try
        {
            Webhooks::verify($case['body'], ['webhook-id' => ''] + $case['headers'], $case['secret'], $case['now']);
            self::fail('The request was accepted');
        }
        catch (WebhookException $refused)
        {
            self::assertSame('headers', $refused->reason);
            self::assertStringContainsString('webhook-id', $refused->getMessage());
        }
    }

    public function testATimestampThatIsNotANumberIsRefusedForItsTimestamp(): void
    {
        $case = self::named('coho-event');
        try
        {
            Webhooks::verify($case['body'], ['webhook-timestamp' => '1793628191.0'] + $case['headers'], $case['secret'], $case['now']);
            self::fail('The request was accepted');
        }
        catch (WebhookException $refused)
        {
            self::assertSame('timestamp', $refused->reason);
        }
    }

    public function testTheToleranceCanBeNarrowed(): void
    {
        $case = self::named('coho-event');
        try
        {
            Webhooks::verify($case['body'], $case['headers'], $case['secret'], $case['now'], 10);
            self::fail('The request was accepted');
        }
        catch (WebhookException $refused)
        {
            self::assertSame('timestamp', $refused->reason);
        }
    }
}
