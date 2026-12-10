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

    public function send(string $submissionId, int $accountId, int $revision, string $payloadHash, callable $submit, ?callable $copy = null, ?callable $archive = null): array
    {
        $claim = $this->journal->claim($submissionId, $accountId, $revision, $payloadHash);
        if (!isset($claim['attempt'])) return $claim;
        try {
            $result = $submit();
        } catch (Throwable) {
            $result = ['outcome'=>'unknown', 'accepted_recipients'=>[], 'rejected_recipients'=>[]];
        }
        $receipt = $this->journal->finish($submissionId, $claim['attempt'], $result, $copy !== null || $archive !== null, $archive !== null);
        if ($receipt['outcome'] === 'accepted' && ($copy !== null || $archive !== null)) {
            $archiveStatus = null;
            if ($archive !== null) {
                try {
                    $file = $archive();
                    $archiveStatus = ['status'=>'stored', 'catalog_id'=>$file['id']];
                } catch (Throwable) {
                    $archiveStatus = ['status'=>'unavailable'];
                }
            }
            try {
                $copyStatus = $copy === null ? 'unavailable' : $copy();
            } catch (Throwable) {
                $copyStatus = 'unknown';
            }
            return $this->journal->finishSentCopy($submissionId, $claim['attempt'], $receipt, $copyStatus, $archiveStatus);
        }
        return $receipt;
    }
}
