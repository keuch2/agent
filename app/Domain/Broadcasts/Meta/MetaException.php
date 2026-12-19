<?php

namespace App\Domain\Broadcasts\Meta;

use RuntimeException;

/**
 * An error answered by Meta's Graph API (or the failure to reach it).
 */
final class MetaException extends RuntimeException
{
    /**
     * Errors that will repeat for every recipient: the broadcast stops
     * instead of failing each message. 0 and 190: token; 10 and 200:
     * permissions; 4, 80007, 130429 and 131048: rate and spam limits;
     * 131042: payment method; 132000-132015: the template itself; 131031:
     * account locked; 133010: number not registered.
     */
    private const array FATAL = [0, 4, 10, 190, 200, 80007, 130429, 131031, 131042, 131048, 132001, 132007, 132015, 133010];

    public function __construct(string $message, public readonly int $metaCode = 0, public readonly ?string $userMessage = null)
    {
        parent::__construct($message, $metaCode);
    }

    public function stopsBroadcast(): bool
    {
        return in_array($this->metaCode, self::FATAL, true);
    }

    /**
     * What to show the user: Meta's own explanation when it gives one.
     */
    public function forUser(): string
    {
        return $this->userMessage ?? $this->getMessage();
    }
}
