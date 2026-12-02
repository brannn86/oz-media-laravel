<?php

namespace App\Support\YouTube;

use RuntimeException;

/**
 * A YouTube or Google OAuth error. `reason` is YouTube's own (quotaExceeded,
 * liveChatEnded, …) or OAuth's (invalid_grant), so callers can react to it.
 */
class YouTubeException extends RuntimeException
{
    public function __construct(string $message, public readonly ?string $reason = null, public readonly int $status = 0)
    {
        parent::__construct($message, $status);
    }

    /** The connection was revoked or expired: the channel must be connected again. */
    public function isRevoked(): bool
    {
        return $this->reason === 'invalid_grant';
    }

    /** The broadcast's chat is over (or was never on). */
    public function isChatGone(): bool
    {
        return in_array($this->reason, ['liveChatEnded', 'liveChatDisabled', 'liveChatNotFound'], true);
    }

    /** Worth retrying in a moment: network trouble, rate limits, YouTube having a bad minute. */
    public function isTemporary(): bool
    {
        return $this->status === 0 || $this->status === 429 || $this->status >= 500 || $this->reason === 'rateLimitExceeded';
    }
}
