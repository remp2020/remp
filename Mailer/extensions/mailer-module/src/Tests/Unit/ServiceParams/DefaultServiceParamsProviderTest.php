<?php
declare(strict_types=1);

namespace Tests\Unit\ServiceParams;

use Nette\Application\LinkGenerator;
use Nette\Caching\Storages\MemoryStorage;
use Nette\DI\Container;
use Nette\Utils\ArrayHash;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Remp\MailerModule\Models\ServiceParams\DefaultServiceParamsProvider;
use Remp\MailerModule\Repositories\ActiveRow;
use Remp\MailerModule\Repositories\BatchesRepository;

class DefaultServiceParamsProviderTest extends TestCase
{
    private const BATCH_ID = 1;

    private array $originalEnv = [];

    public function setUp(): void
    {
        foreach (['UNSUBSCRIBE_URL', 'SETTINGS_URL'] as $key) {
            $this->originalEnv[$key] = $_ENV[$key] ?? null;
        }
    }

    public function tearDown(): void
    {
        foreach ($this->originalEnv as $key => $value) {
            if ($value === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $value;
            }
        }
    }

    public static function urlsDataProvider(): array
    {
        return [
            'UrlWithoutQuery_ShouldAppendToken' => [
                'unsubscribeUrl' => 'https://crm.example.com/mail/mail-settings/un-subscribe-email/%type%',
                'settingsUrl' => 'https://crm.example.com/email-settings',
                'autoLogin' => '?token=abc123',
                'variantCode' => null,
                'expectedUnsubscribe' => 'https://crm.example.com/mail/mail-settings/un-subscribe-email/newsletter?token=abc123',
                'expectedSettings' => 'https://crm.example.com/email-settings?token=abc123',
            ],
            'UrlWithQuery_ShouldKeepQueryAndAppendToken' => [
                'unsubscribeUrl' => 'https://crm.example.com/remp-mailer/mail-settings/un-subscribe-email/%type%?successUrl=https%3A%2F%2Fwww.example.com%2Fucet%2Fnewslettery%3Funsubscribed%3D1',
                'settingsUrl' => 'https://crm.example.com/email-settings?utm_source=email',
                'autoLogin' => '?token=abc123',
                'variantCode' => null,
                'expectedUnsubscribe' => 'https://crm.example.com/remp-mailer/mail-settings/un-subscribe-email/newsletter?successUrl=https%3A%2F%2Fwww.example.com%2Fucet%2Fnewslettery%3Funsubscribed%3D1&token=abc123',
                'expectedSettings' => 'https://crm.example.com/email-settings?utm_source=email&token=abc123',
            ],
            'VariantBatch_ShouldAppendTokenAndVariantCode' => [
                'unsubscribeUrl' => 'https://crm.example.com/mail/mail-settings/un-subscribe-email/%type%',
                'settingsUrl' => 'https://crm.example.com/email-settings',
                'autoLogin' => '?token=abc123',
                'variantCode' => 'weekly',
                'expectedUnsubscribe' => 'https://crm.example.com/mail/mail-settings/un-subscribe-email/newsletter?token=abc123&variantCode=weekly',
                'expectedSettings' => 'https://crm.example.com/email-settings?token=abc123',
            ],
            'VariantBatchWithQuery_ShouldAppendTokenAndVariantCode' => [
                'unsubscribeUrl' => 'https://crm.example.com/remp-mailer/mail-settings/un-subscribe-email/%type%?successUrl=https%3A%2F%2Fwww.example.com%2Fucet%2Fnewslettery%3Funsubscribed%3D1',
                'settingsUrl' => 'https://crm.example.com/email-settings',
                'autoLogin' => '?token=abc123',
                'variantCode' => 'weekly',
                'expectedUnsubscribe' => 'https://crm.example.com/remp-mailer/mail-settings/un-subscribe-email/newsletter?successUrl=https%3A%2F%2Fwww.example.com%2Fucet%2Fnewslettery%3Funsubscribed%3D1&token=abc123&variantCode=weekly',
                'expectedSettings' => 'https://crm.example.com/email-settings?token=abc123',
            ],
            'NoAutoLogin_ShouldKeepUrlsUnchanged' => [
                'unsubscribeUrl' => 'https://crm.example.com/remp-mailer/mail-settings/un-subscribe-email/%type%?successUrl=https%3A%2F%2Fwww.example.com%2Fucet%2Fnewslettery%3Funsubscribed%3D1',
                'settingsUrl' => 'https://crm.example.com/email-settings',
                'autoLogin' => null,
                'variantCode' => null,
                'expectedUnsubscribe' => 'https://crm.example.com/remp-mailer/mail-settings/un-subscribe-email/newsletter?successUrl=https%3A%2F%2Fwww.example.com%2Fucet%2Fnewslettery%3Funsubscribed%3D1',
                'expectedSettings' => 'https://crm.example.com/email-settings',
            ],
        ];
    }

    #[DataProvider('urlsDataProvider')]
    public function testProvideUnsubscribeAndSettingsUrls(
        string $unsubscribeUrl,
        string $settingsUrl,
        ?string $autoLogin,
        ?string $variantCode,
        string $expectedUnsubscribe,
        string $expectedSettings,
    ): void {
        $_ENV['UNSUBSCRIBE_URL'] = $unsubscribeUrl;
        $_ENV['SETTINGS_URL'] = $settingsUrl;

        $provider = $this->createProvider($variantCode);
        $params = $provider->provide(
            $this->createTemplate(),
            'user@example.com',
            $variantCode ? self::BATCH_ID : null,
            $autoLogin,
        );

        $this->assertSame($expectedUnsubscribe, $params['unsubscribe']);
        $this->assertSame($expectedSettings, $params['settings']);
    }

    private function createProvider(?string $variantCode): DefaultServiceParamsProvider
    {
        $batchesRepository = $this->createMock(BatchesRepository::class);
        if ($variantCode) {
            $batchesRepository->method('find')->with(self::BATCH_ID)->willReturn(
                $this->createRow([
                    'mail_job' => $this->createRow([
                        'mail_type_variant' => $this->createRow([
                            'id' => 1,
                            'code' => $variantCode,
                            'title' => 'Variant',
                        ]),
                    ]),
                ])
            );
        } else {
            $batchesRepository->expects($this->never())->method('find');
        }

        /** @var Container $container */
        $container = $GLOBALS['container'];

        return new DefaultServiceParamsProvider(
            'https://mailer.example.com',
            $batchesRepository,
            new MemoryStorage(),
            $container->getByType(LinkGenerator::class),
        );
    }

    private function createTemplate(): ArrayHash
    {
        return ArrayHash::from([
            'mail_type' => ArrayHash::from([
                'id' => 1,
                'code' => 'newsletter',
                'title' => 'Newsletter',
                'is_external' => false,
            ]),
        ]);
    }

    private function createRow(array $data): ActiveRow
    {
        $row = $this->createStub(ActiveRow::class);
        $row->method('__get')->willReturnCallback(fn (string $key) => $data[$key]);
        return $row;
    }
}
