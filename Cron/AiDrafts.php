<?php
/**
 * SMCstylus_SeoLite – AI drafts worker (cron, every minute).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Cron;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Lock\LockManagerInterface;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\MainCore\Model\Ai\AiException;
use SMCstylus\SeoLite\Model\Ai\DraftQueue;
use SMCstylus\SeoLite\Model\Ai\Suggestions;
use SMCstylus\SeoLite\Model\Config;

/**
 * Takes up to batch_size queued drafts, one AI call each with a pause between calls. A timeout, server error or
 * unusable answer puts the draft back in the queue until max_attempts calls were made; a missing entity fails it at
 * once; AI switched off or not connected stops the run without touching the rest. A rate limit (429, also a daily
 * cap) is not the draft's fault: the attempt is given back, the run stops and the whole queue waits
 * (DraftQueue::pause(): until the provider's reset time when it sent one, else a growing backoff); runs before that time do nothing. One run at a time (named DB lock), in its own cron group, taking no new draft after TIME_BUDGET seconds.
 * The attempt is counted before the call, so a draft that kills the process (e.g. an image) cannot loop forever.
 * Logs counts and error codes only, never prompt or answer text.
 */
class AiDrafts
{
    public const LOCK = 'smc_seolite_ai_drafts';
    /** Seconds after which a run takes no new draft (a call already started may add up to its own timeout). */
    public const TIME_BUDGET = 50;
    /** AI unavailable for every draft: the run stops, the drafts stay queued. */
    private const STOP = ['disabled', 'not_allowed', 'not_configured', 'not_connected', 'provider_disabled', 'reconnect_required', 'sign_in'];

    public function __construct(
        private readonly Config $config,
        private readonly Suggestions $suggestions,
        private readonly DraftQueue $queue,
        private readonly ResourceConnection $resource,
        private readonly LockManagerInterface $locks,
        private readonly LoggerManager $loggers
    ) {
    }

    /**
     * @return void
     */
    public function execute(): void
    {
        if (!$this->config->aiBulkOn()) {
            return;
        }
        try {
            $this->run();
        } catch (\Throwable $e) {
            $this->loggers->getForModule('SMCstylus_SeoLite')->error('AI drafts run failed: ' . get_class($e));
        }
    }

    /**
     * @param int $budget seconds (tests pass 0: one draft per run)
     * @param int[] $only only these drafts (tests next to real drafts); [] = the queue
     * @return array{ready:int,failed:int,requeued:int,stopped:string,running?:bool,paused_until?:int}
     */
    public function run(int $budget = self::TIME_BUDGET, array $only = []): array
    {
        $started = microtime(true);
        $paused = $this->queue->pausedUntil();
        if ($paused) {
            return ['ready' => 0, 'failed' => 0, 'requeued' => 0, 'stopped' => 'paused', 'paused_until' => $paused];
        }
        if (!$this->locks->lock(self::LOCK, 0)) {
            return ['ready' => 0, 'failed' => 0, 'requeued' => 0, 'stopped' => '', 'running' => true];
        }
        $out = ['ready' => 0, 'failed' => 0, 'requeued' => 0, 'stopped' => ''];
        try {
            $db = $this->resource->getConnection();
            $select = $db->select()->from($this->queue->table())->where('status = ?', 'queued')
                ->order('draft_id')->limit($this->config->aiBulk('batch_size'));
            if ($only) {
                $select->where('draft_id IN (?)', array_map('intval', $only));
            }
            $rows = $db->fetchAll($select);
            $max = $this->config->aiBulk('max_attempts');
            $pause = $this->config->aiBulk('pause_ms');
            $images = true;
            $resumed = false;
            foreach ($rows as $i => $row) {
                if ($i > 0 && microtime(true) - $started >= $budget) {
                    $out['stopped'] = 'time';
                    break;
                }
                if ($i > 0 && $pause > 0) {
                    usleep($pause * 1000);
                }
                $id = (int)$row['draft_id'];
                $attempts = (int)$row['attempts'] + 1;
                if ($attempts > $max) {
                    // Counted before a call that never came back (process died): give up on it.
                    $this->queue->update([$id], ['status' => 'failed', 'error_code' => $row['error_code'] ?: 'error'], ['queued']);
                    $out['failed']++;
                    continue;
                }
                $this->queue->update([$id], ['attempts' => $attempts], ['queued']);
                try {
                    $draft = $this->suggestions->draft($row, $images);
                    if ($row['field'] === 'image_alt' && !empty($draft['image_sent']) && !$draft['vision']) {
                        // An image was sent and not looked at: no point sending more in this run (none attached says nothing).
                        $images = false;
                    }
                    $this->queue->update([$id], [
                        'status' => 'ready', 'draft_value' => $draft['value'], 'name' => mb_substr($draft['name'], 0, 255),
                        'provider' => $draft['provider'], 'model' => mb_substr($draft['model'], 0, 255),
                        'agent' => mb_substr($draft['agent'], 0, 255), 'attempts' => $attempts, 'error_code' => null,
                    ], ['queued']);
                    $out['ready']++;
                    if (!$resumed) {
                        $this->queue->resume();
                        $resumed = true;
                    }
                } catch (AiException $e) {
                    $code = substr($e->errorCode, 0, 32);
                    if (in_array($code, self::STOP, true)) {
                        // Not the draft's fault: the attempt is given back.
                        $this->queue->update([$id], ['attempts' => $attempts - 1], ['queued']);
                        $out['stopped'] = $code;
                        break;
                    }
                    if ($code === 'http_429') {
                        // Rate limit or daily cap: attempt given back, the whole queue waits.
                        $this->queue->update([$id], ['attempts' => $attempts - 1, 'error_code' => $code], ['queued']);
                        $out['requeued']++;
                        $out['stopped'] = $code;
                        $out['paused_until'] = $this->queue->pause($e->retryAfter);
                        break;
                    }
                    $again = $code === 'timeout' || $code === 'bad_response' || preg_match('/^http_(0|5\d\d)$/', $code);
                    $failed = !$again || $attempts >= $max;
                    $this->queue->update([$id], ['status' => $failed ? 'failed' : 'queued', 'attempts' => $attempts, 'error_code' => $code], ['queued']);
                    $out[$failed ? 'failed' : 'requeued']++;
                } catch (\Throwable $e) {
                    $this->queue->update([$id], ['status' => 'failed', 'attempts' => $attempts, 'error_code' => 'error'], ['queued']);
                    $out['failed']++;
                    $this->loggers->getForModule('SMCstylus_SeoLite')->error('AI draft ' . $id . ' failed: ' . get_class($e));
                }
            }
        } finally {
            $this->locks->unlock(self::LOCK);
        }
        if ($out['ready'] || $out['failed'] || $out['requeued'] || $out['stopped']) {
            $this->loggers->getForModule('SMCstylus_SeoLite')->info('AI drafts run', $out);
        }
        return $out;
    }
}
