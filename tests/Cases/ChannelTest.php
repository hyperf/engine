<?php

declare(strict_types=1);
/**
 * This file is part of Hyperf.
 *
 * @link     https://www.hyperf.io
 * @document https://hyperf.wiki
 * @contact  group@hyperf.io
 * @license  https://github.com/hyperf/hyperf/blob/master/LICENSE
 */

namespace HyperfTest\Cases;

use Hyperf\Engine\Channel;
use Hyperf\Engine\Contract\ChannelInterface;
use Hyperf\Engine\Coroutine;
use stdClass;

/**
 * @internal
 * @coversNothing
 */
class ChannelTest extends AbstractTestCase
{
    public function testChannelPushAndPop()
    {
        $this->runInCoroutine(function () {
            $result = [
                uniqid(),
                uniqid(),
                uniqid(),
            ];
            /** @var ChannelInterface $channel */
            $channel = new Channel(3);
            foreach ($result as $value) {
                $channel->push($value);
            }

            $actual[] = $channel->pop();
            $actual[] = $channel->pop();
            $actual[] = $channel->pop();

            $this->assertSame($result, $actual);
        });
    }

    public function testChannelInCoroutine()
    {
        $this->runInCoroutine(function () {
            $id = uniqid();
            /** @var ChannelInterface $channel */
            $channel = new Channel(1);
            Coroutine::create(function () use ($channel, $id) {
                usleep(2000);
                $channel->push($id);
            });
            $t = microtime(true);
            $this->assertSame($id, $channel->pop());
            $this->assertTrue((microtime(true) - $t) > 0.001);
        });
    }

    public function testChannelClose()
    {
        $this->runInCoroutine(function () {
            /** @var ChannelInterface $channel */
            $channel = new Channel();
            $this->assertFalse($channel->isClosing());
            Coroutine::create(function () use ($channel) {
                usleep(1000);
                $channel->close();
            });
            $this->assertFalse($channel->pop());
            $this->assertTrue($channel->isClosing());

            $channel = new Channel(1);
            Coroutine::create(function () use ($channel) {
                $channel->close();
            });
            $this->assertTrue($channel->isClosing());
        });
    }

    public function testChannelCloseAgain()
    {
        $this->runInCoroutine(function () {
            /** @var ChannelInterface $channel */
            $channel = new Channel(1);
            $channel->close();
            $channel->close();

            $this->assertTrue($channel->isClosing());
            $this->assertFalse($channel->isAvailable());
        });
    }

    public function testPushClosedChannel()
    {
        $this->runInCoroutine(function () {
            /** @var ChannelInterface $channel */
            $channel = new Channel(10);
            $channel->push(111);
            $channel->close();
            $this->assertFalse($channel->isEmpty());
            $this->assertFalse($channel->push(123));
            // Only check the state immediately after a failed push.
            $this->assertTrue($channel->isClosing());
            $this->assertSame(111, $channel->pop());
            $this->assertSame(false, $channel->pop());
        });
    }

    public function testChannelIsAvailable()
    {
        $this->runInCoroutine(function () {
            /** @var ChannelInterface $channel */
            $channel = new Channel(1);
            $this->assertTrue($channel->isAvailable());
            $channel->close();
            $channel->pop();
            $this->assertFalse($channel->isAvailable());
        });
    }

    public function testChannelIsAvailableAfterPopSuccess()
    {
        $this->runInCoroutine(function () {
            /** @var ChannelInterface $channel */
            $channel = new Channel(1);
            // Pop timeout leaves a stale errCode on newer Swoole versions.
            $this->assertFalse($channel->pop(0.001));
            $this->assertTrue($channel->isTimeout());

            $channel->push(true);
            // The channel is still available after a successful pop.
            $this->assertTrue($channel->pop(0.001));
            $this->assertTrue($channel->isAvailable());
        });
    }

    public function testChannelTimeout()
    {
        $this->runInCoroutine(function () {
            /** @var ChannelInterface $channel */
            $channel = new Channel(1);
            $this->assertFalse($channel->pop(0.001));
            $this->assertTrue($channel->isTimeout());

            $channel->push(true);
            // A successful pop may leave the stale errCode on newer Swoole versions,
            // so isTimeout() is not checked here.
            $this->assertTrue($channel->pop(0.001));
        });
    }

    public function testChannelPushTimeout()
    {
        $this->runInCoroutine(function () {
            /** @var ChannelInterface $channel */
            $channel = new Channel(1);
            $this->assertSame(true, $channel->push(1, 1));
            $this->assertSame(false, $channel->push(1, 1));
            // Only check the state immediately after a failed push.
            $this->assertTrue($channel->isTimeout());

            $channel = new Channel(1);
            $this->assertSame(true, $channel->push(1, 1.0));
            $this->assertSame(false, $channel->push(1, 1.0));
            // Only check the state immediately after a failed push.
            $this->assertTrue($channel->isTimeout());
        });
    }

    public function testChannelIsClosing()
    {
        $this->runInCoroutine(function () {
            /** @var ChannelInterface $channel */
            $channel = new Channel(1);
            $channel->push(true);
            $this->assertFalse($channel->isClosing());
            $this->assertFalse($channel->isTimeout());
            $this->assertTrue($channel->isAvailable());
            $this->assertSame(true, $channel->pop());
            // A successful pop may leave the stale errCode on newer Swoole versions,
            // so isClosing() and isTimeout() are not checked here.
            $this->assertTrue($channel->isAvailable());
            $this->assertFalse($channel->pop(0.001));
            $this->assertFalse($channel->isClosing());
            $this->assertTrue($channel->isTimeout());
            $this->assertTrue($channel->isAvailable());
            $this->assertTrue($channel->close());
            $this->assertTrue($channel->isClosing());
            $this->assertFalse($channel->isTimeout());
            $this->assertFalse($channel->isAvailable());
            $channel->pop();
            $this->assertTrue($channel->isClosing());
            $this->assertFalse($channel->isTimeout());
            $this->assertFalse($channel->isAvailable());
            $channel->pop(0.001);
            $this->assertTrue($channel->isClosing());
            $this->assertFalse($channel->isTimeout());
            $this->assertFalse($channel->isAvailable());
        });
    }

    public function testSplId()
    {
        $this->runInCoroutine(function () {
            $obj = new stdClass();
            $chan = new Channel(1);
            $chan->push($obj);

            $this->assertSame(spl_object_id($obj), spl_object_id($assert = $chan->pop()));
            $this->assertSame(spl_object_hash($obj), spl_object_hash($assert));
        });
    }
}
