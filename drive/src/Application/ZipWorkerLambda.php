<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Application;

use Aws\Lambda\LambdaClient;
use RuntimeException;

/** Private worker transport. Never retry an ambiguous staging invocation. */
final class ZipWorkerLambda
{
    private LambdaClient $client;
    private string $function;

    public function __construct()
    {
        $this->function=trim((string)getenv('ARCADECLOUD_ZIP_LAMBDA_FUNCTION'));
        if (!ZipLambdaExplorerService::enabled() || $this->function==='') throw new RuntimeException('Lambda ZIP no configurada.');
        $this->client=new LambdaClient(['version'=>'latest','region'=>getenv('ARCADECLOUD_ZIP_LAMBDA_REGION') ?: 'us-east-1',
            'retries'=>0,'http'=>['timeout'=>930,'connect_timeout'=>5]]);
    }

    public function call(string $action,array $payload=[]): array
    {
        if (!in_array($action,['capabilities','plan_extract','stage_extract','stage_compress'],true)) throw new RuntimeException('Acción ZIP no permitida.');
        $response=$this->client->invoke(['FunctionName'=>$this->function,'InvocationType'=>'RequestResponse',
            'Payload'=>json_encode(['action'=>$action]+$payload,JSON_THROW_ON_ERROR)]);
        $raw=(string)$response['Payload'];
        if (isset($response['FunctionError']) || strlen($raw)>4194304) throw new RuntimeException('Respuesta Lambda inválida.');
        $envelope=json_decode($raw,true,64,JSON_THROW_ON_ERROR);
        $body=json_decode($envelope['body']??'',true,64,JSON_THROW_ON_ERROR);
        if (($envelope['statusCode']??null)!==200 || !is_array($body) || ($body['ok']??null)!==true) throw new RuntimeException('Lambda no confirmó la operación.');
        return $body;
    }
}
