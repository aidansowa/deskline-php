<?php
declare(strict_types=1);
namespace Deskline;
/** Deskline PHP SDK. Zero dependencies, PHP 8.1 or later.
 * Not yet published on Packagist. Install from source until then.
 * Sample and mock tested only, not real-file verified. */
final class DesklineError extends \Exception {
 public function __construct(public int $status, public string $errorCode, string $message, public string $fix='', public string $guideUrl='', public ?string $requestId=null, public array $details=[]) { parent::__construct($message); }
}
final class TransportError extends \Exception { public string $errorCode='TRANSPORT_ERROR'; }
final class Client {
 public const VERSION='0.1.0';
 public const RECORD_TYPES=["customers", "items", "invoices", "payments", "vendors", "bills", "bill-payments", "accounts", "classes", "terms", "estimates", "sales-orders", "sales-receipts", "credit-memos", "purchase-orders", "employees", "customer-types", "vendor-types", "job-types", "sales-reps", "sales-tax-codes", "payment-methods", "ship-methods", "currencies", "price-levels", "checks", "deposits", "journal-entries", "transfers", "vendor-credits", "item-receipts", "other-names", "customer-messages", "vehicles", "date-driven-terms","credit-card-charges","credit-card-credits","charges","time-trackings","sales-tax-payment-checks","bill-payment-credit-cards","ar-refund-credit-cards","vehicle-mileages","inventory-adjustments","build-assemblies","inventory-transfers","liability-adjustments","ytd-adjustments","billing-rates","payroll-wage-items","payroll-non-wage-items","inventory-sites","inventory-site-locations","unit-of-measure-sets","workers-comp-codes","to-dos","company","host","preferences","special-accounts","item-sites","deleted-lists","deleted-transactions"];
 public const REPORT_TYPES=["profit-and-loss", "balance-sheet", "trial-balance", "general-ledger", "ar-aging", "ap-aging", "sales-by-customer", "sales-by-item", "purchases-by-vendor", "purchases-by-account", "inventory-valuation", "inventory-stock-status", "job-profitability", "budget-vs-actual", "open-sales-orders", "open-purchase-orders","profit-and-loss-by-class","profit-and-loss-by-month","profit-and-loss-by-quarter","profit-and-loss-by-year","cash-flow-summary","cash-flow-by-month","cash-flow-by-account","general-ledger-by-account","income-by-account","expenses-by-account","expenses-by-vendor","expenses-by-class","sales-summary","sales-by-class","sales-by-sales-rep","sales-by-customer-type","sales-by-payment-method","sales-by-terms","sales-by-month","sales-by-item-type","customer-sales-detail","open-invoices","overdue-invoices","ar-aging-detail","customer-balance-summary","customer-ledger","payments-received-by-customer","payments-received-by-method","unapplied-payments","open-credit-memos","purchases-summary","purchases-by-item","purchases-by-class","purchases-by-terms","purchases-by-month","purchases-by-vendor-type","open-bills","overdue-bills","ap-aging-detail","vendor-balance-summary","vendor-ledger","bill-payments-by-method","unapplied-bill-payments","open-vendor-credits","purchase-orders-by-item","item-receipts-by-vendor","inventory-by-item-type","inventory-by-account","inventory-negative-stock","inventory-missing-cost","inventory-sales-velocity","item-margin-summary","job-profitability-by-job-type","job-estimates-vs-actuals","job-cost-summary","budget-vs-actual-by-month","budget-vs-actual-by-account","budget-vs-actual-by-class","sales-tax-summary","sales-tax-by-code","sales-tax-by-customer","payroll-summary-derived","transaction-list","transaction-list-by-type","transaction-list-by-status","transaction-list-by-month","voided-transactions","deposits-by-account","journal-entries-by-account","transfers-by-account","estimates-by-customer","sales-orders-by-customer","account-listing","item-listing"];
 private $transport;
 public function __construct(private string $baseUrl, private string $apiKey, ?callable $transport=null, private int $maxRetries=2, private float $retryBase=0.25) {
  $this->baseUrl=rtrim($baseUrl,'/'); $this->transport=$transport;
 }
 private function uuid(): string { $b=random_bytes(16); $b[6]=chr((ord($b[6])&0x0f)|0x40); $b[8]=chr((ord($b[8])&0x3f)|0x80); return vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split(bin2hex($b),4)); }
 private function send(string $method,string $url,array $headers,?string $body): array {
  if ($this->transport) return ($this->transport)($method,$url,$headers,$body);
  $ctx=stream_context_create(['http'=>['method'=>$method,'header'=>implode("\r\n",array_map(fn($k,$v)=>"$k: $v",array_keys($headers),$headers)),'content'=>$body??'','ignore_errors'=>true,'timeout'=>120]]);
  $raw=@file_get_contents($url,false,$ctx);
  if ($raw===false) throw new TransportError('Deskline transport failed.');
  $status=0; $rh=[];
  foreach ($http_response_header??[] as $line) { if (preg_match('#^HTTP/\S+ (\d+)#',$line,$m)) $status=(int)$m[1]; elseif (str_contains($line,':')) { [$k,$v]=explode(':',$line,2); $rh[strtolower(trim($k))]=trim($v); } }
  return [$status,$rh,$raw];
 }
 private function doRequest(string $method,string $path,array $query=[],?array $body=null,?string $idem=null,bool $disable=false): array {
  $key=null;
  if ($method!=='GET') $key=$idem ?? ($disable?null:$this->uuid());
  $safe=$method==='GET'||$key!==null;
  $qs=''; $clean=array_filter($query,fn($v)=>$v!==null);
  if ($clean) $qs='?'.http_build_query($clean);
  $payload=$body===null?null:json_encode($body);
  for($attempt=0;;$attempt++) {
   $headers=['Authorization'=>'Bearer '.$this->apiKey,'Content-Type'=>'application/json','Accept'=>'application/json','User-Agent'=>'deskline-php/'.self::VERSION];
   if($key) $headers['Idempotency-Key']=$key;
   try { [$status,$rh,$raw]=$this->send($method,$this->baseUrl.$path.$qs,$headers,$payload); }
   catch (TransportError $e) { if($safe&&$attempt<$this->maxRetries) { usleep((int)($this->retryBase*(2**$attempt)*1e6)); continue; } throw $e; }
   if($safe&&$attempt<$this->maxRetries&&in_array($status,[429,502,503,504],true)) { $wait=isset($rh['retry-after'])?(float)$rh['retry-after']:$this->retryBase*(2**$attempt); usleep((int)($wait*1e6)); continue; }
   if($status>=400) {
    $d=json_decode($raw,true); $e=is_array($d)&&isset($d['error'])?$d['error']:[];
    throw new DesklineError($status,$e['code']??'UNKNOWN_ERROR',$e['message']??"Deskline request failed with status $status.",$e['fix']??'',$e['guideUrl']??'', $e['details']['requestId']??($rh['x-request-id']??null), $e['details']??[]);
   }
   return [$status,$rh,$raw];
  }
 }
 public function request(string $method,string $path,array $query=[],?array $body=null): array { [,,$raw]=$this->doRequest($method,$path,$query,$body); $d=json_decode($raw,true); return is_array($d)?$d:[]; }
 public function requestText(string $method,string $path,array $query=[]): string { [,,$raw]=$this->doRequest($method,$path,$query); return $raw; }
 private function listParams(array $o): array { $p=[]; foreach(['limit','cursor','sort','updatedAfter'] as $k) if(isset($o[$k])) $p[$k]=$o[$k]; return $p; }
 public function listRecords(string $conn,string $type,array $o=[]): array { return $this->request('GET',"/v1/connections/".rawurlencode($conn)."/$type",$this->listParams($o)); }
 public function getRecord(string $conn,string $type,string $id): array { return $this->request('GET',"/v1/connections/".rawurlencode($conn)."/$type/".rawurlencode($id)); }
 public function createRecord(string $conn,string $type,array $in,?string $idem=null,bool $disable=false): array { [,,$raw]=$this->doRequest('POST',"/v1/connections/".rawurlencode($conn)."/$type",[],$in,$idem,$disable); return json_decode($raw,true)?:[]; }
 public function updateRecord(string $conn,string $type,string $id,array $in): array { return $this->request('PATCH',"/v1/connections/".rawurlencode($conn)."/$type/".rawurlencode($id),[],$in); }
 public function voidRecord(string $conn,string $type,string $id,string $edit): array { return $this->request('POST',"/v1/connections/".rawurlencode($conn)."/$type/".rawurlencode($id)."/void",[],['editSequence'=>$edit,'confirm'=>true]); }
 public function deleteRecord(string $conn,string $type,string $id,string $edit): array { return $this->request('DELETE',"/v1/connections/".rawurlencode($conn)."/$type/".rawurlencode($id),[],['editSequence'=>$edit,'confirm'=>true]); }
 public function iterateRecords(string $conn,string $type,array $o=[]): \Generator { $seen=[]; while(true) { $page=$this->listRecords($conn,$type,$o); $data=$page['data']??[]; foreach($data as $r) yield $r; if(empty($page['nextCursor'])||!$data||isset($seen[$page['nextCursor']])) return; $seen[$page['nextCursor']]=true; $o['cursor']=$page['nextCursor']; } }
 public function listAllRecords(string $conn,string $type,array $o=[]): array { return iterator_to_array($this->iterateRecords($conn,$type,$o),false); }
 public function setCustomFields(string $conn,string $type,string $id,array $fields): array { $cur=$this->getRecord($conn,$type,$id); $d=$cur['data']??[]; return $this->updateRecord($conn,$type,$id,['customFields'=>array_merge($d['customFields']??[],$fields),'editSequence'=>$d['editSequence']??null]); }
 public function rawQbxml(string $conn,array $body): array { [,,$raw]=$this->doRequest('POST',"/v1/connections/".rawurlencode($conn)."/raw-qbxml",[],$body,null,true); return json_decode($raw,true)?:[]; }
 public function batch(string $conn,array $operations,bool $preview=false): array { $b=['operations'=>$operations]; if($preview)$b['preview']=true; return $this->request('POST',"/v1/connections/".rawurlencode($conn)."/batch",[],$b); }
 public function previewBatch(string $conn,array $operations): array { return $this->batch($conn,$operations,true); }
 public function iterateChanges(string $conn,array $params=[]): \Generator { $params['order']='asc'; $seen=[]; while(true) { $page=$this->listChanges($conn,$params); $data=$page['data']??[]; foreach($data as $r) yield $r; if(empty($page['hasMore'])||empty($page['nextCursor'])||!$data||isset($seen[$page['nextCursor']])) return; $seen[$page['nextCursor']]=true; $params['cursor']=$page['nextCursor']; } }
 public function listAllChanges(string $conn,array $params=[]): array { return iterator_to_array($this->iterateChanges($conn,$params),false); }
 public function forConnection(string $conn): BoundClient { return new BoundClient($this,$conn); }
 public function forEndUser(string $endUser,string $conn): BoundClient { return new BoundClient($this,$conn,$endUser); }
 public function listCustomers(string $conn, array $o=[]): array { return $this->listRecords($conn, "customers", $o); }
 public function getCustomer(string $conn, string $id): array { return $this->getRecord($conn, "customers", $id); }
 public function createCustomer(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "customers", $in, $idem, $disable); }
 public function updateCustomer(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "customers", $id, $in); }
 public function listItems(string $conn, array $o=[]): array { return $this->listRecords($conn, "items", $o); }
 public function getItem(string $conn, string $id): array { return $this->getRecord($conn, "items", $id); }
 public function createItem(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "items", $in, $idem, $disable); }
 public function updateItem(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "items", $id, $in); }
 public function listInvoices(string $conn, array $o=[]): array { return $this->listRecords($conn, "invoices", $o); }
 public function getInvoice(string $conn, string $id): array { return $this->getRecord($conn, "invoices", $id); }
 public function createInvoice(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "invoices", $in, $idem, $disable); }
 public function updateInvoice(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "invoices", $id, $in); }
 public function voidInvoice(string $conn, string $id, string $edit): array { return $this->voidRecord($conn, "invoices", $id, $edit); }
 public function listPayments(string $conn, array $o=[]): array { return $this->listRecords($conn, "payments", $o); }
 public function getPayment(string $conn, string $id): array { return $this->getRecord($conn, "payments", $id); }
 public function createPayment(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "payments", $in, $idem, $disable); }
 public function updatePayment(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "payments", $id, $in); }
 public function voidPayment(string $conn, string $id, string $edit): array { return $this->voidRecord($conn, "payments", $id, $edit); }
 public function listVendors(string $conn, array $o=[]): array { return $this->listRecords($conn, "vendors", $o); }
 public function getVendor(string $conn, string $id): array { return $this->getRecord($conn, "vendors", $id); }
 public function createVendor(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "vendors", $in, $idem, $disable); }
 public function updateVendor(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "vendors", $id, $in); }
 public function listBills(string $conn, array $o=[]): array { return $this->listRecords($conn, "bills", $o); }
 public function getBill(string $conn, string $id): array { return $this->getRecord($conn, "bills", $id); }
 public function createBill(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "bills", $in, $idem, $disable); }
 public function updateBill(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "bills", $id, $in); }
 public function voidBill(string $conn, string $id, string $edit): array { return $this->voidRecord($conn, "bills", $id, $edit); }
 public function listBillPayments(string $conn, array $o=[]): array { return $this->listRecords($conn, "bill-payments", $o); }
 public function getBillPayment(string $conn, string $id): array { return $this->getRecord($conn, "bill-payments", $id); }
 public function createBillPayment(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "bill-payments", $in, $idem, $disable); }
 public function updateBillPayment(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "bill-payments", $id, $in); }
 public function voidBillPayment(string $conn, string $id, string $edit): array { return $this->voidRecord($conn, "bill-payments", $id, $edit); }
 public function listAccounts(string $conn, array $o=[]): array { return $this->listRecords($conn, "accounts", $o); }
 public function getAccount(string $conn, string $id): array { return $this->getRecord($conn, "accounts", $id); }
 public function createAccount(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "accounts", $in, $idem, $disable); }
 public function updateAccount(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "accounts", $id, $in); }
 public function listClasses(string $conn, array $o=[]): array { return $this->listRecords($conn, "classes", $o); }
 public function getClass(string $conn, string $id): array { return $this->getRecord($conn, "classes", $id); }
 public function createClass(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "classes", $in, $idem, $disable); }
 public function updateClass(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "classes", $id, $in); }
 public function listTerms(string $conn, array $o=[]): array { return $this->listRecords($conn, "terms", $o); }
 public function getTerms(string $conn, string $id): array { return $this->getRecord($conn, "terms", $id); }
 public function createTerms(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "terms", $in, $idem, $disable); }
 public function updateTerms(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "terms", $id, $in); }
 public function listEstimates(string $conn, array $o=[]): array { return $this->listRecords($conn, "estimates", $o); }
 public function getEstimate(string $conn, string $id): array { return $this->getRecord($conn, "estimates", $id); }
 public function createEstimate(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "estimates", $in, $idem, $disable); }
 public function updateEstimate(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "estimates", $id, $in); }
 public function listSalesOrders(string $conn, array $o=[]): array { return $this->listRecords($conn, "sales-orders", $o); }
 public function getSalesOrder(string $conn, string $id): array { return $this->getRecord($conn, "sales-orders", $id); }
 public function createSalesOrder(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "sales-orders", $in, $idem, $disable); }
 public function updateSalesOrder(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "sales-orders", $id, $in); }
 public function listSalesReceipts(string $conn, array $o=[]): array { return $this->listRecords($conn, "sales-receipts", $o); }
 public function getSalesReceipt(string $conn, string $id): array { return $this->getRecord($conn, "sales-receipts", $id); }
 public function createSalesReceipt(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "sales-receipts", $in, $idem, $disable); }
 public function updateSalesReceipt(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "sales-receipts", $id, $in); }
 public function voidSalesReceipt(string $conn, string $id, string $edit): array { return $this->voidRecord($conn, "sales-receipts", $id, $edit); }
 public function listCreditMemos(string $conn, array $o=[]): array { return $this->listRecords($conn, "credit-memos", $o); }
 public function getCreditMemo(string $conn, string $id): array { return $this->getRecord($conn, "credit-memos", $id); }
 public function createCreditMemo(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "credit-memos", $in, $idem, $disable); }
 public function updateCreditMemo(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "credit-memos", $id, $in); }
 public function voidCreditMemo(string $conn, string $id, string $edit): array { return $this->voidRecord($conn, "credit-memos", $id, $edit); }
 public function listPurchaseOrders(string $conn, array $o=[]): array { return $this->listRecords($conn, "purchase-orders", $o); }
 public function getPurchaseOrder(string $conn, string $id): array { return $this->getRecord($conn, "purchase-orders", $id); }
 public function createPurchaseOrder(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "purchase-orders", $in, $idem, $disable); }
 public function updatePurchaseOrder(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "purchase-orders", $id, $in); }
 public function listEmployees(string $conn, array $o=[]): array { return $this->listRecords($conn, "employees", $o); }
 public function getEmployee(string $conn, string $id): array { return $this->getRecord($conn, "employees", $id); }
 public function createEmployee(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "employees", $in, $idem, $disable); }
 public function updateEmployee(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "employees", $id, $in); }
 public function listCustomerTypes(string $conn, array $o=[]): array { return $this->listRecords($conn, "customer-types", $o); }
 public function getCustomerType(string $conn, string $id): array { return $this->getRecord($conn, "customer-types", $id); }
 public function createCustomerType(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "customer-types", $in, $idem, $disable); }
 public function updateCustomerType(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "customer-types", $id, $in); }
 public function listVendorTypes(string $conn, array $o=[]): array { return $this->listRecords($conn, "vendor-types", $o); }
 public function getVendorType(string $conn, string $id): array { return $this->getRecord($conn, "vendor-types", $id); }
 public function createVendorType(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "vendor-types", $in, $idem, $disable); }
 public function updateVendorType(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "vendor-types", $id, $in); }
 public function listJobTypes(string $conn, array $o=[]): array { return $this->listRecords($conn, "job-types", $o); }
 public function getJobType(string $conn, string $id): array { return $this->getRecord($conn, "job-types", $id); }
 public function createJobType(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "job-types", $in, $idem, $disable); }
 public function updateJobType(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "job-types", $id, $in); }
 public function listSalesReps(string $conn, array $o=[]): array { return $this->listRecords($conn, "sales-reps", $o); }
 public function getSalesRep(string $conn, string $id): array { return $this->getRecord($conn, "sales-reps", $id); }
 public function createSalesRep(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "sales-reps", $in, $idem, $disable); }
 public function updateSalesRep(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "sales-reps", $id, $in); }
 public function listSalesTaxCodes(string $conn, array $o=[]): array { return $this->listRecords($conn, "sales-tax-codes", $o); }
 public function getSalesTaxCode(string $conn, string $id): array { return $this->getRecord($conn, "sales-tax-codes", $id); }
 public function createSalesTaxCode(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "sales-tax-codes", $in, $idem, $disable); }
 public function updateSalesTaxCode(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "sales-tax-codes", $id, $in); }
 public function listPaymentMethods(string $conn, array $o=[]): array { return $this->listRecords($conn, "payment-methods", $o); }
 public function getPaymentMethod(string $conn, string $id): array { return $this->getRecord($conn, "payment-methods", $id); }
 public function createPaymentMethod(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "payment-methods", $in, $idem, $disable); }
 public function updatePaymentMethod(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "payment-methods", $id, $in); }
 public function listShipMethods(string $conn, array $o=[]): array { return $this->listRecords($conn, "ship-methods", $o); }
 public function getShipMethod(string $conn, string $id): array { return $this->getRecord($conn, "ship-methods", $id); }
 public function createShipMethod(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "ship-methods", $in, $idem, $disable); }
 public function updateShipMethod(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "ship-methods", $id, $in); }
 public function listCurrencies(string $conn, array $o=[]): array { return $this->listRecords($conn, "currencies", $o); }
 public function getCurrency(string $conn, string $id): array { return $this->getRecord($conn, "currencies", $id); }
 public function createCurrency(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "currencies", $in, $idem, $disable); }
 public function updateCurrency(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "currencies", $id, $in); }
 public function listPriceLevels(string $conn, array $o=[]): array { return $this->listRecords($conn, "price-levels", $o); }
 public function getPriceLevel(string $conn, string $id): array { return $this->getRecord($conn, "price-levels", $id); }
 public function createPriceLevel(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "price-levels", $in, $idem, $disable); }
 public function updatePriceLevel(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "price-levels", $id, $in); }
 public function listChecks(string $conn, array $o=[]): array { return $this->listRecords($conn, "checks", $o); }
 public function getCheck(string $conn, string $id): array { return $this->getRecord($conn, "checks", $id); }
 public function createCheck(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "checks", $in, $idem, $disable); }
 public function updateCheck(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "checks", $id, $in); }
 public function voidCheck(string $conn, string $id, string $edit): array { return $this->voidRecord($conn, "checks", $id, $edit); }
 public function listDeposits(string $conn, array $o=[]): array { return $this->listRecords($conn, "deposits", $o); }
 public function getDeposit(string $conn, string $id): array { return $this->getRecord($conn, "deposits", $id); }
 public function createDeposit(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "deposits", $in, $idem, $disable); }
 public function updateDeposit(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "deposits", $id, $in); }
 public function voidDeposit(string $conn, string $id, string $edit): array { return $this->voidRecord($conn, "deposits", $id, $edit); }
 public function listJournalEntries(string $conn, array $o=[]): array { return $this->listRecords($conn, "journal-entries", $o); }
 public function getJournalEntry(string $conn, string $id): array { return $this->getRecord($conn, "journal-entries", $id); }
 public function createJournalEntry(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "journal-entries", $in, $idem, $disable); }
 public function updateJournalEntry(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "journal-entries", $id, $in); }
 public function voidJournalEntry(string $conn, string $id, string $edit): array { return $this->voidRecord($conn, "journal-entries", $id, $edit); }
 public function listTransfers(string $conn, array $o=[]): array { return $this->listRecords($conn, "transfers", $o); }
 public function getTransfer(string $conn, string $id): array { return $this->getRecord($conn, "transfers", $id); }
 public function createTransfer(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "transfers", $in, $idem, $disable); }
 public function updateTransfer(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "transfers", $id, $in); }
 public function voidTransfer(string $conn, string $id, string $edit): array { return $this->voidRecord($conn, "transfers", $id, $edit); }
 public function listVendorCredits(string $conn, array $o=[]): array { return $this->listRecords($conn, "vendor-credits", $o); }
 public function getVendorCredit(string $conn, string $id): array { return $this->getRecord($conn, "vendor-credits", $id); }
 public function createVendorCredit(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "vendor-credits", $in, $idem, $disable); }
 public function updateVendorCredit(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "vendor-credits", $id, $in); }
 public function voidVendorCredit(string $conn, string $id, string $edit): array { return $this->voidRecord($conn, "vendor-credits", $id, $edit); }
 public function listItemReceipts(string $conn, array $o=[]): array { return $this->listRecords($conn, "item-receipts", $o); }
 public function getItemReceipt(string $conn, string $id): array { return $this->getRecord($conn, "item-receipts", $id); }
 public function createItemReceipt(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "item-receipts", $in, $idem, $disable); }
 public function updateItemReceipt(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "item-receipts", $id, $in); }
 public function voidItemReceipt(string $conn, string $id, string $edit): array { return $this->voidRecord($conn, "item-receipts", $id, $edit); }
 public function listOtherNames(string $conn, array $o=[]): array { return $this->listRecords($conn, "other-names", $o); }
 public function getOtherName(string $conn, string $id): array { return $this->getRecord($conn, "other-names", $id); }
 public function createOtherName(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "other-names", $in, $idem, $disable); }
 public function updateOtherName(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "other-names", $id, $in); }
 public function listCustomerMessages(string $conn, array $o=[]): array { return $this->listRecords($conn, "customer-messages", $o); }
 public function getCustomerMessage(string $conn, string $id): array { return $this->getRecord($conn, "customer-messages", $id); }
 public function createCustomerMessage(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "customer-messages", $in, $idem, $disable); }
 public function updateCustomerMessage(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "customer-messages", $id, $in); }
 public function listVehicles(string $conn, array $o=[]): array { return $this->listRecords($conn, "vehicles", $o); }
 public function getVehicle(string $conn, string $id): array { return $this->getRecord($conn, "vehicles", $id); }
 public function createVehicle(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "vehicles", $in, $idem, $disable); }
 public function updateVehicle(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "vehicles", $id, $in); }
 public function listDateDrivenTerms(string $conn, array $o=[]): array { return $this->listRecords($conn, "date-driven-terms", $o); }
 public function getDateDrivenTerms(string $conn, string $id): array { return $this->getRecord($conn, "date-driven-terms", $id); }
 public function createDateDrivenTerms(string $conn, array $in, ?string $idem=null, bool $disable=false): array { return $this->createRecord($conn, "date-driven-terms", $in, $idem, $disable); }
 public function updateDateDrivenTerms(string $conn, string $id, array $in): array { return $this->updateRecord($conn, "date-driven-terms", $id, $in); }
 public function getConnectionStatus(string $connectionId): array { return $this->request("GET", "/v1/connections/".rawurlencode($connectionId)."/status"); }
 public function getSyncSchedule(string $connectionId): array { return $this->request("GET", "/v1/connections/".rawurlencode($connectionId)."/sync-schedule"); }
 public function setSyncSchedule(string $connectionId, array $params=[]): array { return $this->request("PATCH", "/v1/connections/".rawurlencode($connectionId)."/sync-schedule", [], $params); }
 public function previewWrite(string $connectionId, array $params=[]): array { return $this->request("POST", "/v1/connections/".rawurlencode($connectionId)."/preview", [], $params); }
 public function getClosingDate(string $connectionId): array { return $this->request("GET", "/v1/connections/".rawurlencode($connectionId)."/closing-date"); }
 public function setClosingDate(string $connectionId, array $params=[]): array { return $this->request("PATCH", "/v1/connections/".rawurlencode($connectionId)."/closing-date", [], $params); }
 public function getSchema(string $connectionId): array { return $this->request("GET", "/v1/connections/".rawurlencode($connectionId)."/schema"); }
 public function listCustomFieldDefinitions(string $connectionId, array $params=[]): array { return $this->request("GET", "/v1/connections/".rawurlencode($connectionId)."/custom-field-definitions", $params); }
 public function getCustomFieldDefinition(string $connectionId, string $definitionId): array { return $this->request("GET", "/v1/connections/".rawurlencode($connectionId)."/custom-field-definitions/".rawurlencode($definitionId).""); }
 public function createCustomFieldDefinition(string $connectionId, array $params=[]): array { return $this->request("POST", "/v1/connections/".rawurlencode($connectionId)."/custom-field-definitions", [], $params); }
 public function updateCustomFieldDefinition(string $connectionId, string $definitionId, array $params=[]): array { return $this->request("PATCH", "/v1/connections/".rawurlencode($connectionId)."/custom-field-definitions/".rawurlencode($definitionId)."", [], $params); }
 public function deleteCustomFieldDefinition(string $connectionId, string $definitionId): array { return $this->request("DELETE", "/v1/connections/".rawurlencode($connectionId)."/custom-field-definitions/".rawurlencode($definitionId)."", [], ["confirm"=>true]); }
 public function testConnection(string $connectionId): array { return $this->request("POST", "/v1/connections/".rawurlencode($connectionId)."/test", [], []); }
 public function resetMovedFile(string $connectionId): array { return $this->request("POST", "/v1/connections/".rawurlencode($connectionId)."/reset-file", [], []); }
 public function getChangeFeedSettings(string $connectionId): array { return $this->request("GET", "/v1/connections/".rawurlencode($connectionId)."/change-feed/settings"); }
 public function setChangeFeedEnabled(string $connectionId, array $params=[]): array { return $this->request("PATCH", "/v1/connections/".rawurlencode($connectionId)."/change-feed/settings", [], $params); }
 public function listChanges(string $connectionId, array $params=[]): array { return $this->request("GET", "/v1/connections/".rawurlencode($connectionId)."/changes", $params); }
 public function getEnterpriseConfig(string $organizationId): array { return $this->request("GET", "/v1/organizations/".rawurlencode($organizationId)."/enterprise"); }
 public function updateEnterpriseConfig(string $organizationId, array $params=[]): array { return $this->request("PATCH", "/v1/organizations/".rawurlencode($organizationId)."/enterprise", [], $params); }
 public function getEnterprisePacket(string $organizationId): array { return $this->request("GET", "/v1/organizations/".rawurlencode($organizationId)."/enterprise/packet"); }
 public function exportAuditLog(string $organizationId, array $params=[]): array { return $this->request("GET", "/v1/organizations/".rawurlencode($organizationId)."/audit-log/export", $params); }
 public function exportAuditLogCsv(string $organizationId, array $params=[]): string { return $this->requestText("GET", "/v1/organizations/".rawurlencode($organizationId)."/audit-log/export", $params); }
 public function updateMemberRole(string $organizationId, string $memberId, array $params=[]): array { return $this->request("PATCH", "/v1/organizations/".rawurlencode($organizationId)."/members/".rawurlencode($memberId)."", [], $params); }
 public function removeMember(string $organizationId, string $memberId): array { return $this->request("DELETE", "/v1/organizations/".rawurlencode($organizationId)."/members/".rawurlencode($memberId).""); }
 public function listReports(string $connectionId): array { return $this->request("GET", "/v1/connections/".rawurlencode($connectionId)."/reports"); }
 public function getReport(string $connectionId, string $reportType, array $params=[]): array { return $this->request("GET", "/v1/connections/".rawurlencode($connectionId)."/reports/".rawurlencode($reportType)."", $params); }
 public function exportReportCsv(string $connectionId, string $reportType, array $params=[]): string { return $this->requestText("GET", "/v1/connections/".rawurlencode($connectionId)."/reports/".rawurlencode($reportType)."", $params); }
 public function listInventoryQuantities(string $connectionId, array $params=[]): array { return $this->request("GET", "/v1/connections/".rawurlencode($connectionId)."/inventory/quantities", $params); }
 public function listInventorySites(string $connectionId, array $params=[]): array { return $this->request("GET", "/v1/connections/".rawurlencode($connectionId)."/inventory/sites", $params); }
 public function listInventoryAssemblies(string $connectionId, array $params=[]): array { return $this->request("GET", "/v1/connections/".rawurlencode($connectionId)."/inventory/assemblies", $params); }
 public function getInventoryAssembly(string $connectionId, string $assemblyId): array { return $this->request("GET", "/v1/connections/".rawurlencode($connectionId)."/inventory/assemblies/".rawurlencode($assemblyId).""); }
 public function listAttachments(string $connectionId, array $params=[]): array { return $this->request("GET", "/v1/connections/".rawurlencode($connectionId)."/attachments", $params); }
 public function uploadAttachment(string $connectionId, array $params=[]): array { return $this->request("POST", "/v1/connections/".rawurlencode($connectionId)."/attachments", [], $params); }
 public function getAttachment(string $connectionId, string $attachmentId): array { return $this->request("GET", "/v1/connections/".rawurlencode($connectionId)."/attachments/".rawurlencode($attachmentId).""); }
 public function downloadAttachment(string $connectionId, string $attachmentId, array $params=[]): array { return $this->request("GET", "/v1/connections/".rawurlencode($connectionId)."/attachments/".rawurlencode($attachmentId)."", $params); }
 public function deleteAttachment(string $connectionId, string $attachmentId): array { return $this->request("DELETE", "/v1/connections/".rawurlencode($connectionId)."/attachments/".rawurlencode($attachmentId)."", [], ["confirm"=>true]); }
 public function listInventoryAdjustments(string $connectionId, array $params=[]): array { return $this->request("GET", "/v1/connections/".rawurlencode($connectionId)."/inventory/adjustments", $params); }
 public function createInventoryAdjustment(string $connectionId, array $params=[]): array { return $this->request("POST", "/v1/connections/".rawurlencode($connectionId)."/inventory/adjustments", [], $params); }
 public function listInventoryTransfers(string $connectionId, array $params=[]): array { return $this->request("GET", "/v1/connections/".rawurlencode($connectionId)."/inventory/transfers", $params); }
 public function createInventoryTransfer(string $connectionId, array $params=[]): array { return $this->request("POST", "/v1/connections/".rawurlencode($connectionId)."/inventory/transfers", [], $params); }
 public function listInventoryBuilds(string $connectionId, array $params=[]): array { return $this->request("GET", "/v1/connections/".rawurlencode($connectionId)."/inventory/builds", $params); }
 public function createInventoryBuild(string $connectionId, array $params=[]): array { return $this->request("POST", "/v1/connections/".rawurlencode($connectionId)."/inventory/builds", [], $params); }
 public function listInventorySerialLots(string $connectionId, array $params=[]): array { return $this->request("GET", "/v1/connections/".rawurlencode($connectionId)."/inventory/serial-lots", $params); }
 public function createWebhookEndpoint(array $params=[]): array { return $this->request("POST", "/v1/webhook-endpoints", [], $params); }
 public function listWebhookEndpoints(array $params=[]): array { return $this->request("GET", "/v1/webhook-endpoints", $params); }
 public function getWebhookEndpoint(string $endpointId): array { return $this->request("GET", "/v1/webhook-endpoints/".rawurlencode($endpointId).""); }
 public function updateWebhookEndpoint(string $endpointId, array $params=[]): array { return $this->request("PATCH", "/v1/webhook-endpoints/".rawurlencode($endpointId)."", [], $params); }
 public function deleteWebhookEndpoint(string $endpointId): array { return $this->request("DELETE", "/v1/webhook-endpoints/".rawurlencode($endpointId).""); }
 public function rotateWebhookSecret(string $endpointId): array { return $this->request("POST", "/v1/webhook-endpoints/".rawurlencode($endpointId)."/rotate-secret", [], []); }
 public function sendWebhookTestEvent(string $endpointId): array { return $this->request("POST", "/v1/webhook-endpoints/".rawurlencode($endpointId)."/test", [], []); }
 public function listWebhookDeliveries(array $params=[]): array { return $this->request("GET", "/v1/webhook-deliveries", $params); }
 public function retryWebhookDelivery(string $deliveryId): array { return $this->request("POST", "/v1/webhook-deliveries/".rawurlencode($deliveryId)."/retry", [], []); }
 public function replayWebhookDelivery(string $deliveryId): array { return $this->request("POST", "/v1/webhook-deliveries/".rawurlencode($deliveryId)."/replay", [], []); }
 public function listWebhookEvents(array $params=[]): array { return $this->request("GET", "/v1/webhook-events", $params); }
 public function seedSample(): array { return $this->request("POST", "/v1/sample/seed", [], []); }
 public function resetSample(): array { return $this->request("POST", "/v1/sample/reset", [], []); }
 public function exportSample(): array { return $this->request("GET", "/v1/sample/export"); }
 public function listSandboxFaults(): array { return $this->request("GET", "/v1/sample/faults"); }
 public function activateSandboxFault(string $faultId): array { return $this->request("POST", "/v1/sample/faults/".rawurlencode($faultId)."/activate", [], []); }
 public function clearSandboxFault(): array { return $this->request("POST", "/v1/sample/faults/clear", [], []); }
 public function getPlayground(): array { return $this->request("GET", "/v1/sample/playground"); }
 public function runPlayground(array $params=[]): array { return $this->request("POST", "/v1/sample/playground/run", [], $params); }
 public function getStatus(): array { return $this->request("GET", "/v1/status"); }
 public function getStatusHistory(array $params=[]): array { return $this->request("GET", "/v1/status/history", $params); }
 public function getStatusLatency(): array { return $this->request("GET", "/v1/status/latency"); }
 public function subscribeStatus(array $params=[]): array { return $this->request("POST", "/v1/status/subscribe", [], $params); }
 public function unsubscribeStatus(array $params=[]): array { return $this->request("POST", "/v1/status/unsubscribe", [], $params); }
 public function createApiKey(string $connectionId, array $params=[]): array { return $this->request("POST", "/v1/connections/".rawurlencode($connectionId)."/api-keys", [], $params); }
 public function listApiKeys(string $connectionId): array { return $this->request("GET", "/v1/connections/".rawurlencode($connectionId)."/api-keys"); }
 public function renameApiKey(string $connectionId, string $keyId, array $params=[]): array { return $this->request("PATCH", "/v1/connections/".rawurlencode($connectionId)."/api-keys/".rawurlencode($keyId)."", [], $params); }
 public function revokeApiKey(string $connectionId, string $keyId): array { return $this->request("DELETE", "/v1/connections/".rawurlencode($connectionId)."/api-keys/".rawurlencode($keyId).""); }
 // Unified platform (sandbox labelled). Only QuickBooks Desktop
 // core is live; dispatch sends nothing to a destination. Public
 // reads are connectors, coverage, scopes, dispatch preview, and
 // mapping preview. The rest need an account session token as the
 // bearer value; a connection API key is refused there. Mapping
 // rules are arrays with sourceField, targetField, optional
 // transform, and optional defaultValue. Dispatch and Vault
 // session inputs are arrays using the API field names.
 public function listPlatformConnectors(?string $category=null): array { return $this->request("GET", "/v1/platform/connectors", $category===null?[]:["category"=>$category]); }
 public function getPlatformCoverage(?string $category=null, ?string $status=null): array { return $this->request("GET", "/v1/platform/coverage", array_filter(["category"=>$category,"status"=>$status], fn($v)=>$v!==null)); }
 public function previewPlatformDispatch(array $input): array { return $this->request("POST", "/v1/platform/dispatch/preview", [], $input); }
 public function listHostedConnectors(): array { return $this->request("GET", "/v1/platform/hosted-connectors"); }
 public function getHostedConnector(string $id): array { return $this->request("GET", "/v1/platform/hosted-connectors/".rawurlencode($id)); }
 public function hostedConnectorAction(string $id, string $action, array $input=[]): array { return $this->request("POST", "/v1/platform/hosted-connectors/".rawurlencode($id)."/actions/".rawurlencode($action), [], $input); }
 public function unifiedDispatch(array $input): array { return $this->request("POST", "/v1/platform/dispatch", [], $input); }
 public function iterateUnifiedDispatch(array $input): \Generator { $input["operation"]="list"; $seen=[]; while(true) { $page=$this->unifiedDispatch($input); $data=$page["data"]??[]; foreach($data as $r) yield $r; $pg=$page["pagination"]??[]; if(empty($pg["hasMore"])||!$data||empty($pg["nextCursor"])||isset($seen[$pg["nextCursor"]])) return; $seen[$pg["nextCursor"]]=true; $input["cursor"]=$pg["nextCursor"]; } }
 public function listAllUnifiedDispatch(array $input): array { return iterator_to_array($this->iterateUnifiedDispatch($input), false); }
 public function getPlatformSettings(): array { return $this->request("GET", "/v1/platform/settings"); }
 public function previewPlatformMapping(array $record, array $mappings): array { return $this->request("POST", "/v1/platform/mappings/preview", [], ["record"=>$record,"mappings"=>$mappings]); }
 public function savePlatformMappings(array $mappings): array { return $this->request("PUT", "/v1/platform/mappings", [], ["mappings"=>$mappings]); }
 public function listPlatformScopes(): array { return $this->request("GET", "/v1/platform/scopes"); }
 public function savePlatformScopes(array $scopes): array { return $this->request("PUT", "/v1/platform/scopes", [], ["scopes"=>$scopes]); }
 public function createVaultSession(array $input): array { return $this->request("POST", "/v1/platform/vault/sessions", [], $input); }
 public function getVaultSession(string $sessionId): array { return $this->request("GET", "/v1/platform/vault/sessions/".rawurlencode($sessionId)); }
 public function revokeVaultSession(string $sessionId): array { return $this->request("POST", "/v1/platform/vault/sessions/".rawurlencode($sessionId)."/revoke", [], []); }
 public function savePlatformVaultEmbed(array $input): array { return $this->request("PUT", "/v1/platform/vault-embed", [], $input); }
 public function checkPlatformVaultOrigin(string $origin): array { return $this->request("POST", "/v1/platform/vault-embed/check-origin", [], ["origin"=>$origin]); }
 public function listPlatformLogs(array $params=[]): array { return $this->request("GET", "/v1/platform/logs", $params); }
 public function exportPlatformLogs(?int $limit=null): array { return $this->request("GET", "/v1/platform/logs/export", $limit===null?[]:["limit"=>$limit]); }
 public function exportPlatformLogsCsv(?int $limit=null): string { $q=["format"=>"csv"]; if($limit!==null) $q["limit"]=$limit; return $this->requestText("GET", "/v1/platform/logs/export", $q); }
 public function getPlatformHardening(): array { return $this->request("GET", "/v1/platform/hardening"); }
 public function getNormalizationCoverage(array $params=[]): array { return $this->request("GET", "/v1/platform/normalization-coverage", $params); }
 public function measureNormalization(array $input): array { return $this->request("POST", "/v1/platform/normalization-coverage/measure", [], $input); }
 public function getPlatformRetention(): array { return $this->request("GET", "/v1/platform/retention"); }
 public function getVaultOneLine(?string $serviceId=null): array { return $this->request("GET", "/v1/platform/vault/one-line", $serviceId===null?[]:["serviceId"=>$serviceId]); }
 public function previewAiGuardrails(array $input): array { return $this->request("POST", "/v1/platform/ai/guardrails/preview", [], $input); }
 public function platformProxy(array $input): array { return $this->request("POST", "/v1/platform/proxy", [], $input); }
}
final class BoundClient {
 public function __construct(private Client $client, public string $connectionId, public ?string $endUserId=null) {}
 public function __call(string $name,array $args): mixed { return $this->client->$name($this->connectionId,...$args); }
}
function verifyWebhookSignature(string $secret,string $rawBody,?string $header,int $tolerance=300,?int $now=null): bool {
 if(!$secret||!$header) return false; $parts=[];
 foreach(explode(',',$header) as $piece) { $kv=explode('=',$piece,2); if(count($kv)===2) $parts[trim($kv[0])]=trim($kv[1]); }
 if(!isset($parts['t'],$parts['v1'])||!ctype_digit(ltrim($parts['t'],'-'))||!preg_match('/^[0-9a-f]{64}$/',$parts['v1'])) return false;
 $ts=(int)$parts['t']; if(abs(($now??time())-$ts)>$tolerance) return false;
 return hash_equals(hash_hmac('sha256',"$ts.".$rawBody,$secret),$parts['v1']);
}
