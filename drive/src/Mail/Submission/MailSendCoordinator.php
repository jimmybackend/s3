<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Submission;

use Throwable;

/** Persists a claim before any provider submission. Does not retry ambiguous outcomes. */
final class MailSendCoordinator
{
    public function __construct(private readonly MailSubmissionRepository $journal)
    {
    }

    public function send(string $submissionId, int $accountId, int $revision, string $payloadHash, callable $submit): array
    {
        $claim = $this->journal->claim($submissionId, $accountId, $revision, $payloadHash);
        if (!isset($claim['attempt'])) return $claim;
        try {
            $result = $submit();
        } catch (Throwable) {
            $result = ['outcome'=>'unknown', 'accepted_recipients'=>[], 'rejected_recipients'=>[]];
        }
        return $this->journal->finish($submissionId, $claim['attempt'], $result);
    }
}
