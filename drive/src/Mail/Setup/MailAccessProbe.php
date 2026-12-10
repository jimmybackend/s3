<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Setup;

use ArcadeCloud\Drive\Mail\Transport\{MailEndpoint,ExternalMailConnector,ExternalMailAddressPolicy,InstitutionalImapConnector,ReadOnlyImapSession,SmtpSubmissionSession};
use RuntimeException;

/** Server-only transport probe primitives. Caller must authorize account and revision,
 * select destinations from trusted provider profile or owner-scoped saved endpoints,
 * and apply rate limits and worker isolation before invocation. No HTTP wiring.
 */
final class MailAccessProbe
{
    private function external(MailEndpoint $endpoint):mixed
    {
        $connector=new ExternalMailConnector(new ExternalMailAddressPolicy());
        return $endpoint->security==='implicit_tls'?$connector->connectImplicitTls($endpoint):$connector->connectStartTls($endpoint);
    }

    public function externalImap(MailEndpoint $endpoint,string $mode,string $identity,#[\SensitiveParameter] string $secret):void
    {
        if ($endpoint->protocol!=='imap') throw new RuntimeException('Invalid IMAP probe.');
        $this->verifyImap($this->external($endpoint),$endpoint,$mode,$identity,$secret);
    }

    /** Only for separately entitled institutional mailboxes. Never use for arbitrary hostnames. */
    public function institutionalImap(string $identity,#[\SensitiveParameter] string $password):void
    {
        $connector=new InstitutionalImapConnector();
        $this->verifyImap($connector->connect(),$connector->endpoint(),'password',$identity,$password);
    }

    private function verifyImap(mixed $socket,MailEndpoint $endpoint,string $mode,string $identity,#[\SensitiveParameter] string $secret):void
    {
        $session=null;
        try {
            $session=new ReadOnlyImapSession($socket,$endpoint);
            $session->authenticate($mode,$identity,$secret);
            $session->verifyInbox();
        } finally {
            if ($session!==null) $session->close();
            elseif (is_resource($socket)) fclose($socket);
        }
    }

    /** Authentication only: does not establish sender permission, delivery, or mailbox ownership. */
    public function externalSmtp(MailEndpoint $endpoint,string $mode,string $identity,#[\SensitiveParameter] string $secret,string $sender):void
    {
        if ($endpoint->protocol!=='smtp') throw new RuntimeException('Invalid SMTP probe.');
        $socket=$this->external($endpoint);$session=null;
        try {
            $session=new SmtpSubmissionSession($socket,$endpoint,$sender);
            $session->authenticate($mode,$identity,$secret);
        } finally {
            if ($session!==null) $session->close();
            elseif (is_resource($socket)) fclose($socket);
        }
    }
}
