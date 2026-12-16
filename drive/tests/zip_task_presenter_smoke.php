<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Application/ZipTaskPresenter.php';
use ArcadeCloud\Drive\Application\ZipTaskPresenter;
$base=['JobId'=>str_repeat('a',32),'Operation'=>'extract','Status'=>'queued','VerifiedItems'=>0,'TotalItems'=>null,'WriteStarted'=>0,'CanRetry'=>0,'CreatedAt'=>'2026-12-15 00:00:00','UpdatedAt'=>'2026-12-15 00:00:00','PayloadJson'=>'private','PlanJson'=>'private'];
$n=0;
function check(bool $ok): void {global $n;if (!$ok) throw new RuntimeException('ZIP task contract failed');$n++;}
function view(array $changes=[],bool $enabled=true): array {global $base;return ZipTaskPresenter::present(array_replace($base,$changes),$enabled);}
function actions(array $v): array {return array_column($v['actions'],'id');}
check(view()['control_id']==='zip:'.str_repeat('a',32));
check(view()['progress']===null);
check(actions(view())===['cancel','start']);
check(actions(view([],false))===['cancel']);
check(view(['Status'=>'staging'])['progress']===null);
check(view(['Status'=>'publishing','TotalItems'=>8,'VerifiedItems'=>3])['progress']===37);
check(actions(view(['Status'=>'publishing']))===[]);
check(view(['Status'=>'verifying','TotalItems'=>8,'VerifiedItems'=>8])['progress']===99);
check(view(['Status'=>'completed'])['progress']===100);
check(actions(view(['Status'=>'completed']))===['dismiss']);
check(view(['Status'=>'cancel_requested'])['status']==='stopping');
check(view(['Status'=>'recovery_required'])['status']==='recovery_required');
check(actions(view(['Status'=>'recovery_required','CanRetry'=>1]))===[]);
check(actions(view(['Status'=>'failed','CanRetry'=>1]))===['retry','dismiss']);
check(actions(view(['Status'=>'failed','CanRetry'=>0]))===['dismiss']);
check(!str_contains(json_encode(view()),'private'));
echo "ZIP task presenter: $n checks passed\n";
