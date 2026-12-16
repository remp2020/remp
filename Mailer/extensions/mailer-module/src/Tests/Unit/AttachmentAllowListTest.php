<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Remp\MailerModule\Models\Mailer\AttachmentAllowList;
use RuntimeException;

class AttachmentAllowListTest extends TestCase
{
    private const string ATTACHMENTS_DIRECTORY = __DIR__ . '/fixtures/attachments';

    public static function provideFiles(): array
    {
        return [
            'FileInAllowedDirectory_ShouldReturnRealPath' => [
                'allowedDirectories' => [self::ATTACHMENTS_DIRECTORY],
                'file' => self::ATTACHMENTS_DIRECTORY . '/../attachments/invoice.txt',
                'expectedFile' => realpath(self::ATTACHMENTS_DIRECTORY . '/invoice.txt'),
            ],
            'ParentTraversal_ShouldReturnNull' => [
                'allowedDirectories' => [self::ATTACHMENTS_DIRECTORY],
                'file' => self::ATTACHMENTS_DIRECTORY . '/../../' . basename(__FILE__),
                'expectedFile' => null,
            ],
            'SiblingDirectoryWithSamePrefix_ShouldReturnNull' => [
                'allowedDirectories' => [self::ATTACHMENTS_DIRECTORY],
                'file' => self::ATTACHMENTS_DIRECTORY . '-private/invoice.txt',
                'expectedFile' => null,
            ],
            'StreamWrapperToAllowedFile_ShouldReturnNull' => [
                'allowedDirectories' => [self::ATTACHMENTS_DIRECTORY],
                'file' => 'php://filter/resource=' . self::ATTACHMENTS_DIRECTORY . '/invoice.txt',
                'expectedFile' => null,
            ],
            'DirectoryInsteadOfFile_ShouldReturnNull' => [
                'allowedDirectories' => [__DIR__ . '/fixtures'],
                'file' => self::ATTACHMENTS_DIRECTORY,
                'expectedFile' => null,
            ],
            'NullByte_ShouldReturnNull' => [
                'allowedDirectories' => [self::ATTACHMENTS_DIRECTORY],
                'file' => self::ATTACHMENTS_DIRECTORY . "/invoice.txt\0.pdf",
                'expectedFile' => null,
            ],
            'EmptyList_ShouldReturnNull' => [
                'allowedDirectories' => [],
                'file' => self::ATTACHMENTS_DIRECTORY . '/invoice.txt',
                'expectedFile' => null,
            ],
        ];
    }

    #[DataProvider('provideFiles')]
    public function testResolveAllowedFile(array $allowedDirectories, string $file, ?string $expectedFile): void
    {
        $attachmentAllowList = new AttachmentAllowList();
        foreach ($allowedDirectories as $allowedDirectory) {
            $attachmentAllowList->allowDirectory($allowedDirectory);
        }

        $this->assertSame($expectedFile, $attachmentAllowList->resolveAllowedFile($file));
    }

    public function testResolveAllowedFileThrowsWhenAllowedDirectoryDoesNotExist(): void
    {
        $attachmentAllowList = new AttachmentAllowList();
        $attachmentAllowList->allowDirectory(__DIR__ . '/fixtures/missing');

        $this->expectException(RuntimeException::class);

        $attachmentAllowList->resolveAllowedFile(self::ATTACHMENTS_DIRECTORY . '/invoice.txt');
    }

    public static function provideUrls(): array
    {
        return [
            'AllowedDomain_ShouldBeAllowed' => [
                'url' => 'https://attachments.example.com/invoice.pdf',
                'expectedAllowed' => true,
            ],
            'AllowedDomainInUpperCase_ShouldBeAllowed' => [
                'url' => 'HTTP://ATTACHMENTS.EXAMPLE.COM/invoice.pdf',
                'expectedAllowed' => true,
            ],
            'Subdomain_ShouldNotBeAllowed' => [
                'url' => 'https://internal.attachments.example.com/invoice.pdf',
                'expectedAllowed' => false,
            ],
            'ParentDomain_ShouldNotBeAllowed' => [
                'url' => 'https://example.com/invoice.pdf',
                'expectedAllowed' => false,
            ],
            'DomainWithAllowedSuffix_ShouldNotBeAllowed' => [
                'url' => 'https://notattachments.example.com/invoice.pdf',
                'expectedAllowed' => false,
            ],
            'UserInfoWithAllowedDomain_ShouldNotBeAllowed' => [
                'url' => 'https://attachments.example.com@internal.example.org/invoice.pdf',
                'expectedAllowed' => false,
            ],
            'FtpOnAllowedDomain_ShouldNotBeAllowed' => [
                'url' => 'ftp://attachments.example.com/invoice.pdf',
                'expectedAllowed' => false,
            ],
            'LocalFile_ShouldNotBeAllowed' => [
                'url' => self::ATTACHMENTS_DIRECTORY . '/invoice.txt',
                'expectedAllowed' => false,
            ],
        ];
    }

    #[DataProvider('provideUrls')]
    public function testIsUrlAllowed(string $url, bool $expectedAllowed): void
    {
        $attachmentAllowList = new AttachmentAllowList();
        $attachmentAllowList->allowDomain('attachments.example.com');

        $this->assertSame($expectedAllowed, $attachmentAllowList->isUrlAllowed($url));
    }

    public function testIsUrlAllowedWithEmptyListShouldNotBeAllowed(): void
    {
        $attachmentAllowList = new AttachmentAllowList();
        $attachmentAllowList->allowDirectory(self::ATTACHMENTS_DIRECTORY);

        $this->assertFalse($attachmentAllowList->isUrlAllowed('https://attachments.example.com/invoice.pdf'));
    }
}
