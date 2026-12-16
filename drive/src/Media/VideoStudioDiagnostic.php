<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Media;

final class VideoStudioDiagnostic
{
    public static function format(\Throwable $error, string $jobId, string $stage, string $worker): string
    {
        $prefix = preg_match('/^\[[A-Z_]+\]/',$error->getMessage(),$m) ? $m[0].' ' : '';
        $context = 'Tarea: '.$jobId.' | Nodo: '.$worker.' | UTC: '.gmdate(DATE_ATOM).' | Etapa: '.$stage;
        for ($cause=$error; $cause!==null; $cause=$cause->getPrevious()) {
            if ($cause instanceof \Aws\Exception\AwsException) {
                $operation = $cause->getCommand()->getName();
                $code = $cause->getAwsErrorCode() ?? 'UnknownError';
                $permission = match($operation) {
                    'ListObjectsV2'=>'s3:ListBucket',
                    'HeadObject','GetObject'=>'s3:GetObject',
                    'PutObject','CreateMultipartUpload','UploadPart','CompleteMultipartUpload'=>'s3:PutObject',
                    'AbortMultipartUpload'=>'s3:AbortMultipartUpload',
                    default=>null,
                };
                return $prefix.$context.' | AWS: '.$operation.' / '.$code.' | HTTP: '.($cause->getStatusCode()??'N/D').' | Request ID: '.($cause->getAwsRequestId()??'N/D')
                    .($permission!==null && in_array($code,['AccessDenied','Forbidden'],true) ? ' | Revisar '.$permission.', políticas del bucket y KMS si corresponde.' : '');
            }
        }
        // Never disclose raw database statements, credentials, or presigned URLs.
        if ($error instanceof \mysqli_sql_exception) return $prefix.$context.' | MySQL: '.$error->getCode().' | SQLSTATE: '.$error->getSqlState();
        $message = preg_replace('~https?://[^\s]+~i','[URL omitida]',$error->getMessage()) ?? '';
        $message = preg_replace('~(?i)(authorization|password|secret|token|credential|signature|access[_-]?key)\s*[:=]\s*[^\s,;]+~','$1=[omitido]',$message) ?? '';
        $message = preg_replace('/\b(?:AKIA|ASIA)[A-Z0-9]{16}\b/','[credencial omitida]',$message) ?? '';
        return $prefix.$context.' | '.get_class($error).' | '.basename($error->getFile()).':'.$error->getLine().' | '.mb_substr($message,0,3000);
    }
}
