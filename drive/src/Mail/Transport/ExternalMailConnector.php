<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Transport;

use RuntimeException;

/** Resolve then dial a numeric address, retaining the original DNS TLS identity.
 * No authentication or message commands are implemented here.
 */
final class ExternalMailConnector
{
    public function __construct(private ExternalMailAddressPolicy $policy) {}

    public function connectImplicitTls(MailEndpoint $endpoint): mixed
    {
        if ($endpoint->security !== 'implicit_tls') {
            throw new RuntimeException('STARTTLS requires a protocol-aware adapter.');
        }
        return $this->dial($endpoint, true);
    }

    public function connectStartTls(MailEndpoint $endpoint): mixed
    {
        if ($endpoint->security !== 'starttls') throw new RuntimeException('STARTTLS endpoint required.');
        $socket = $this->dial($endpoint, false);
        (new StartTlsNegotiator())->upgrade($socket, $endpoint);
        return $socket;
    }

    private function dial(MailEndpoint $endpoint, bool $implicitTls): mixed
    {
        $records = @dns_get_record($endpoint->host . '.', DNS_A | DNS_AAAA);
        if (!is_array($records)) throw new RuntimeException('Mail DNS lookup failed.');
        $addresses = [];
        foreach ($records as $record) {
            if (($record['type'] ?? '') === 'A') $addresses[] = $record['ip'] ?? null;
            if (($record['type'] ?? '') === 'AAAA') $addresses[] = $record['ipv6'] ?? null;
        }
        $approved = $this->policy->approve($endpoint, $addresses);
        // Interleave families and keep a single validated DNS snapshot.
        $candidates=$this->connectionOrder($endpoint,$approved);
        $deadline=hrtime(true)+$endpoint->timeout*1000000000;
        foreach ($candidates as $i=>$address) {
            $remaining=($deadline-hrtime(true))/1000000000;
            if ($remaining<=0) break;
            $attempt=min($remaining,max(0.1,$remaining/(count($candidates)-$i)));
            $target=str_contains($address,':')?'['.$address.']':$address;
            $context=stream_context_create($endpoint->tlsOptions());
            // Retry only connection establishment, never authentication or message submission.
            $socket=@stream_socket_client(
                ($implicitTls?'tls://':'tcp://').$target.':'.$endpoint->port,
                $errno,$error,$attempt,STREAM_CLIENT_CONNECT,$context
            );
            if (!is_resource($socket)) continue;
            if (hrtime(true)>$deadline || !stream_set_timeout($socket,$endpoint->timeout)) {
                fclose($socket);
                throw new RuntimeException('Mail connection budget or timeout unavailable.');
            }
            return $socket;
        }
        throw new RuntimeException('Secure mail connection failed.');
    }

    /** Deterministic, bounded plan; validate the entire input before choosing candidates. */
    public function connectionOrder(MailEndpoint $endpoint,array $addresses): array
    {
        $approved=$this->policy->approve($endpoint,$addresses);
        $v4=[];$v6=[];
        foreach ($approved as $ip) {
            if (str_contains($ip,':')) $v6[]=$ip;
            else $v4[]=$ip;
        }
        $preferV6=str_contains($approved[0],':');
        $result=[];
        for ($i=0;count($result)<4 && ($i<count($v4)||$i<count($v6));$i++) {
            foreach ($preferV6?[$v6,$v4]:[$v4,$v6] as $family) {
                if (isset($family[$i])) $result[]=$family[$i];
                if (count($result)===4) break;
            }
        }
        return $result;
    }
}
