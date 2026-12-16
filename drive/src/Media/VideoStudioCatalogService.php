<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Media;
use ArcadeCloud\Drive\Core\DriveApplication;
use ArcadeCloud\Drive\View\FileViewHelper;
use RuntimeException;
final class VideoStudioCatalogService {
    public function __construct(private DriveApplication $app) {}
    public function list(int $owner,array $input): array {
    $q=is_string($input['q']??null)?trim($input['q']):'';
    if(strlen($q)>200) throw new RuntimeException('Búsqueda demasiado larga.');
    $page=max(1,min(1000,(int)($input['page']??1)));
    $offset=($page-1)*30;
    $pattern='%'.str_replace(['!','%','_'],['!!','!%','!_'],$q).'%';
    $type=$input['type']??'video';
    $extensions=match($type){
        'audio'=>['mp3','wav','m4a','aac','flac','ogg'],
        'image'=>['jpg','jpeg','png','webp'],
        'visual'=>['jpg','jpeg','png','webp','mp4'],
        'video',''=>['mp4'],
        default=>throw new RuntimeException('Tipo de recurso inválido.'),
    };
    $extensionFilter="LOWER(SUBSTRING_INDEX(Nombre,'.',-1)) IN ('".implode("','",$extensions)."')";
    $stmt=$this->app->db()->prepare("SELECT Nombre,Ruta,Encriptado,Tamano,AccessType,PasswordHash,SecureHint FROM FileS3 WHERE user_id_=? AND Found=1 AND ($extensionFilter) AND LOWER(Nombre) LIKE LOWER(?) ESCAPE '!' ORDER BY id_ DESC LIMIT 31 OFFSET ?");
    if(!$stmt) throw new RuntimeException('No se pudo consultar el catálogo.');
    $stmt->bind_param('isi',$owner,$pattern,$offset);
    $stmt->execute();
    $rows=$stmt->get_result();
    $items=[];$count=0;
    while($row=$rows->fetch_assoc()){
        if(++$count>30) break;
        if(FileViewHelper::isLocked($row)) continue;
        $key=FileViewHelper::buildS3Key((string)$row['Ruta'],(string)$row['Encriptado']);
        if($key==='') continue;
        $items[]=['key'=>$key,'name'=>(string)$row['Nombre'],'bytes'=>max(0,(int)$row['Tamano']),'type'=>match(strtolower(pathinfo((string)$row['Nombre'],PATHINFO_EXTENSION))){'mp4'=>'video','jpg','jpeg','png','webp'=>'image',default=>'audio'}];
    }
    $stmt->close();
    return ['ok'=>true,'items'=>$items,'page'=>$page,'more'=>$count>30];
    }
}
