<?php
require __DIR__.'/../src/Client.php';
use Deskline\Client; use Deskline\DesklineError;
$calls=[]; $idem=null;
$transport=function($m,$url,$h,$b) use (&$calls,&$idem) { $calls[]=$url; if($m==='POST') { $idem=$h['Idempotency-Key']??null; return [200,[],'{"data":{"id":"1"}}']; } if(str_contains($url,'cursor=abc')) return [200,[],'{"data":[{"id":"2"}]}']; return [200,[],'{"data":[{"id":"1"}],"nextCursor":"abc"}']; };
$c=new Client('https://example.test','sk_test',$transport,2,0.001);
$all=$c->listAllRecords('conn_1','customers'); assert(count($all)===2);
$c->createCustomer('conn_1',['name'=>'A']); assert(!empty($idem));
assert(count(Client::RECORD_TYPES)===63);
$ts=time(); $body='{"id":"evt_1"}'; $sig=hash_hmac('sha256',"$ts.".$body,'secret');
assert(Deskline\verifyWebhookSignature('secret',$body,"t=$ts,v1=$sig"));
$err=new Client('https://x','k',fn()=> [409,[],'{"error":{"code":"DUPLICATE","message":"dup","details":{"requestId":"req_1"}}}']);
try { $err->getCustomer('c','1'); assert(false); } catch(DesklineError $e) { assert($e->errorCode==='DUPLICATE'&&$e->requestId==='req_1'); }

$seen=[]; $dispatchCalls=0;
$platformTransport=function($m,$url,$h,$b) use (&$seen,&$dispatchCalls) {
 $seen[]="$m $url";
 if(str_ends_with($url,'/v1/platform/dispatch')) {
  $dispatchCalls++;
  if($dispatchCalls===1) return [200,[],'{"sandbox":true,"liveVerified":false,"data":[{"id":"a"}],"pagination":{"limit":1,"cursor":"0","nextCursor":"1","hasMore":true,"totalSample":2},"dispatch":{"sent":false}}'];
  assert(str_contains($b,'"cursor":"1"'));
  return [200,[],'{"sandbox":true,"liveVerified":false,"data":[{"id":"b"}],"pagination":{"limit":1,"cursor":"1","nextCursor":null,"hasMore":false,"totalSample":2},"dispatch":{"sent":false}}'];
 }
 if(str_contains($url,'format=csv')) return [200,[],"id,requestId\n"];
 return [200,[],'{"sandbox":true,"liveVerified":false,"data":[]}'];
};
$pc=new Client('https://example.test','session_test',$platformTransport,2,0.001);
$all=$pc->listAllUnifiedDispatch(['consumerId'=>'eu_1','serviceId'=>'hubspot','resource'=>'companies','limit'=>1,'scopes'=>['companies:read'],'mappings'=>[['sourceField'=>'name','targetField'=>'label','transform'=>'upper']]]);
assert(count($all)===2 && $all[1]['id']==='b');
$pc->createVaultSession(['consumerId'=>'eu_1','serviceId'=>'hubspot','mode'=>'embed','embedOrigin'=>'https://app.example.com']);
$pc->getVaultSession('vs_1'); $pc->revokeVaultSession('vs_1');
$pc->previewPlatformMapping(['name'=>'Acme'],[['sourceField'=>'name','targetField'=>'label']]);
$pc->savePlatformMappings([['sourceField'=>'name','targetField'=>'label']]);
$pc->listPlatformScopes(); $pc->savePlatformScopes(['companies:read']);
$pc->listPlatformLogs(['channel'=>'mcp','limit'=>5]);
assert(str_contains($pc->exportPlatformLogsCsv(5),'id,requestId'));
foreach([
 'POST https://example.test/v1/platform/dispatch',
 'POST https://example.test/v1/platform/vault/sessions',
 'GET https://example.test/v1/platform/vault/sessions/vs_1',
 'POST https://example.test/v1/platform/vault/sessions/vs_1/revoke',
 'POST https://example.test/v1/platform/mappings/preview',
 'PUT https://example.test/v1/platform/mappings',
 'GET https://example.test/v1/platform/scopes',
 'PUT https://example.test/v1/platform/scopes',
 'GET https://example.test/v1/platform/logs?channel=mcp&limit=5',
 'GET https://example.test/v1/platform/logs/export?format=csv&limit=5',
] as $want) assert(in_array($want,$seen,true),$want);
echo "php sdk ok\n";
