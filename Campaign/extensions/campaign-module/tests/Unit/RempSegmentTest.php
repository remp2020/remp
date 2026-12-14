<?php

namespace Remp\CampaignModule\Tests\Unit;

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Remp\CampaignModule\CampaignSegment;
use Remp\CampaignModule\Contracts\Remp\Segment;

class RempSegmentTest extends TestCase
{
    public static function checkedIdProvider(): array
    {
        return [
            'RegularId_ShouldStayUnchanged' => [
                'checkedId' => 'user-123',
                'expectedPath' => '/segments/my_segment/users/check/user-123',
            ],
            'Uuid_ShouldStayUnchanged' => [
                'checkedId' => '9c5e1b4e-8d1c-4c43-9f6e-2b7d1f0b6a11',
                'expectedPath' => '/segments/my_segment/users/check/9c5e1b4e-8d1c-4c43-9f6e-2b7d1f0b6a11',
            ],
            'DotSegments_ShouldNotLeaveCheckEndpoint' => [
                'checkedId' => '../../../segments',
                'expectedPath' => '/segments/my_segment/users/check/%2E%2E%2F%2E%2E%2F%2E%2E%2Fsegments',
            ],
            'DoubleDot_ShouldNotLeaveCheckEndpoint' => [
                'checkedId' => '..',
                'expectedPath' => '/segments/my_segment/users/check/%2E%2E',
            ],
            'SlashQueryAndFragment_ShouldStayInPathSegment' => [
                'checkedId' => 'a/b?x=1#c',
                'expectedPath' => '/segments/my_segment/users/check/a%2Fb%3Fx%3D1%23c',
            ],
        ];
    }

    #[DataProvider('checkedIdProvider')]
    public function testCheckUserKeepsIdInSinglePathSegment(string $checkedId, string $expectedPath)
    {
        $history = [];
        $handler = HandlerStack::create(new MockHandler([new Response(200, [], '{"check": true}')]));
        $handler->push(Middleware::history($history));

        $segment = new Segment('http://segments:8082/', 5, $handler);
        $campaignSegment = new class extends CampaignSegment {
            public function getOverrides()
            {
                return [];
            }
        };
        $campaignSegment->code = 'my_segment';

        $this->assertTrue($segment->checkUser($campaignSegment, $checkedId));
        $this->assertCount(1, $history);
        $this->assertSame($expectedPath, $history[0]['request']->getUri()->getPath());
        $this->assertSame('', $history[0]['request']->getUri()->getFragment());
    }
}
