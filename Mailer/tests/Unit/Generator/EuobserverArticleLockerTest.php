<?php
declare(strict_types=1);

namespace Tests\Unit\Generator;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Remp\Mailer\Models\Generators\EuobserverArticleLocker;

class EuobserverArticleLockerTest extends TestCase
{
    private const string EO_LOCK = <<<HTML
        <!-- wp:eo/lock -->
        <div id="lock" class="wp-block-eo-lock"></div>
        <!-- /wp:eo/lock -->
        HTML;

    private EuobserverArticleLocker $locker;

    protected function setUp(): void
    {
        $this->locker = new EuobserverArticleLocker();
    }

    private static function nnLock(?string $type = null): string
    {
        $attributes = $type === null ? '' : ' {"type":"' . $type . '"}';
        $resolvedType = $type ?? 'hard';

        return <<<HTML
            <!-- wp:nn/lock{$attributes} -->
            <div id="p_lock__{$resolvedType}" class="wp-block-nn-lock p_lock p_lock__{$resolvedType}"></div>
            <!-- /wp:nn/lock -->
            HTML;
    }

    public static function lockedPostProvider(): array
    {
        return [
            'NnLockWithoutType_ShouldCut' => [
                '<p>before</p>' . self::nnLock() . '<p>after</p>',
                '<p>before</p>',
            ],
            'NnLockHardType_ShouldCut' => [
                '<p>before</p>' . self::nnLock('hard') . '<p>after</p>',
                '<p>before</p>',
            ],
            'EoLock_ShouldCut' => [
                '<p>before</p>' . self::EO_LOCK . '<p>after</p>',
                '<p>before</p>',
            ],
            'NnLockOtherType_ShouldNotCut' => [
                '<p>before</p>' . self::nnLock('club') . '<p>after</p>',
                '<p>before</p>' . self::nnLock('club') . '<p>after</p>',
            ],
            'OtherTypeBeforeHardLock_ShouldCutAtHardLock' => [
                '<p>a</p>' . self::nnLock('club') . '<p>b</p>' . self::nnLock() . '<p>c</p>',
                '<p>a</p>' . self::nnLock('club') . '<p>b</p>',
            ],
            'TwoLocks_ShouldCutAtFirst' => [
                '<p>a</p>' . self::nnLock() . '<p>b</p>' . self::nnLock() . '<p>c</p>',
                '<p>a</p>',
            ],
            'NoLock_ShouldReturnFullContent' => [
                '<p>before</p><p>after</p>',
                '<p>before</p><p>after</p>',
            ],
        ];
    }

    #[DataProvider('lockedPostProvider')]
    public function testGetLockedPost(string $post, string $expected): void
    {
        self::assertSame($expected, $this->locker->getLockedPost($post));
    }

    public function testInjectLockedMessageAppendsSnippetInclude(): void
    {
        self::assertStringContainsString(
            "<p>content</p>\n\n{{ include('eo-button-red'",
            $this->locker->injectLockedMessage('<p>content</p>'),
        );
    }
}
