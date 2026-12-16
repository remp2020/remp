<?php
declare(strict_types=1);

namespace Remp\Mailer\Models\Generators;

use Remp\MailerModule\Models\Generators\ArticleLockerInterface;
use Remp\MailerModule\Models\Generators\WordpressBlocks;

final class EuobserverArticleLocker implements ArticleLockerInterface
{
    private const string LOCK_MARKER = '<!-- remp:lock -->';

    public function getLockedPost(string $post): string
    {
        // Shared block: <!-- wp:nn/lock -->
        $marked = WordpressBlocks::replace(
            html: $post,
            name: 'nn/lock',
            callback: static function (array $attributes): ?string {
                // `hard` is the default type, and the editor omits attributes left at their default.
                $type = strtolower((string) ($attributes['type'] ?? 'hard'));
                return $type === 'hard' ? self::LOCK_MARKER : null;
            },
        );

        // Deprecated EUobserver-specific block, to be removed with the block itself: <!-- wp:eo/lock -->
        $marked = WordpressBlocks::replace(
            html: $marked,
            name: 'eo/lock',
            callback: static fn(): string => self::LOCK_MARKER,
        );

        $lockPos = strpos($marked, self::LOCK_MARKER);
        if ($lockPos === false) {
            return $post;
        }
        return substr($marked, 0, $lockPos);
    }

    public function injectLockedMessage(string $post): string
    {
        return $post . "\n\n{{ include('eo-button-red', {href: 'https://account.euobserver.com/membership', text: 'Subscribe to read the full story'}) }}\n";
    }
}
