<?php
namespace App\Controllers;
class BorrowRequestsController extends BaseController {
 public function index(){
    try{$this->borrowingService()->refreshOverdue();}catch(\Throwable){}
    $filters=['q'=>(string)$this->request->getGet('q'),'view'=>(string)$this->request->getGet('view')];
    $page=$this->repository()->borrowingRecordsPage($this->role(),$this->userId(),$filters,$this->page(),20);
    $itemsByRequest=[];
    if($this->role()!=='borrower') foreach($page['rows'] as $r) if(in_array($r['status'],['approved','released','overdue'],true)) $itemsByRequest[$r['id']]=$this->repository()->borrowRequestItems((int)$r['id']);
    return view('borrow_requests/index',['title'=>$this->role()==='borrower'?'My Borrowings':'Borrowings','requests'=>$page['rows'],'itemsByRequest'=>$itemsByRequest,'pagerLinks'=>$this->pagerLinks($page['page'],20,$page['total']),'total'=>$page['total']]);
 }
 public function legacyIndex(){
    $query=$this->request->getGet();
    if(($query['status']??'')==='overdue'){$query['view']='overdue';unset($query['status']);}
    elseif(!isset($query['view'])){
        $legacy=$query['status']??$query['decision']??'';
        $mapped=match($legacy){'rejected'=>'disapproved','released'=>'not_returned','pending','approved','returned','disapproved','cancelled'=>$legacy,default=>''};
        if($mapped!=='')$query['view']=$mapped;
    }
    return redirect()->to(site_url('borrowings').($query?'?'.http_build_query($query):''));
 }
 public function create(){
    $equipment=$this->repository()->equipmentOptions();$preselectId=(int)$this->request->getGet('equipment_id');$preselectQty=max(1,(int)($this->request->getGet('quantity')??1));
    $preselectWarning=$this->request->getGet('equipment_id')!==null&&!in_array($preselectId,array_map('intval',array_column($equipment,'id')),true);
    if($preselectWarning)$preselectId=0;
    return view('borrow_requests/create',['title'=>'New Borrowing Request','equipment'=>$equipment,'preselectId'=>$preselectId,'preselectQty'=>$preselectQty,'preselectWarning'=>$preselectWarning]);
 }
 public function store(){if(!$this->validate('borrowRequest'))return redirect()->back()->withInput()->with('errors',$this->validator->getErrors());$ids=$this->request->getPost('equipment_id');$qtys=$this->request->getPost('quantity');$errors=[];$items=[];if(!is_array($ids)||!is_array($qtys)||!$ids){$errors['equipment_id']='Select at least one equipment item.';}else{foreach($ids as $i=>$id){$eid=(int)$id;$qty=(int)($qtys[$i]??0);if($eid<1)$errors['equipment_id']='Choose valid equipment for every item row.';if($qty<1)$errors['quantity']='Every item quantity must be at least 1.';$items[]=['equipment_id'=>$eid,'quantity'=>$qty];}}if($errors)return redirect()->back()->withInput()->with('errors',$errors);try{$id=$this->borrowingService()->createRequest($this->userId(),['purpose'=>$this->postString('purpose'),'requested_date'=>$this->postString('requested_date'),'expected_return_date'=>$this->postString('expected_return_date'),'notes'=>$this->postString('notes')],$items);return redirect()->to('/borrow-requests/'.$id)->with('success','Borrowing request submitted.');}catch(\Throwable $e){return redirect()->back()->withInput()->with('error',$this->safeErrorMessage($e,'Request could not be submitted.'));}}
 public function show(int $id){$request=$this->repository()->findBorrowRequest($id);if(!$request)throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();if($this->role()==='borrower'&&(int)$request['borrower_id']!==$this->userId())return redirect()->to('/borrowings')->with('error','You do not have access to that request.');return view('borrow_requests/show',['title'=>$request['request_number'],'request'=>$request,'items'=>$this->repository()->borrowRequestItems($id)]);}
 public function cancel(int $id){try{$this->borrowingService()->cancel($id,$this->userId());return redirect()->to('/borrow-requests/'.$id)->with('success','Request cancelled.');}catch(\Throwable $e){return redirect()->back()->with('error',$this->safeErrorMessage($e,'Request could not be cancelled.'));}}
 public function approve(int $id){try{$this->borrowingService()->approve($id,$this->userId());return redirect()->back()->with('success','Request approved.');}catch(\Throwable $e){return redirect()->back()->with('error',$this->safeErrorMessage($e,'Request could not be approved.'));}}
 public function reject(int $id){if(!$this->validate('borrowReject'))return redirect()->back()->withInput()->with('errors',$this->validator->getErrors())->with('reject_request_id',$id);try{$this->borrowingService()->reject($id,$this->userId(),$this->postString('rejection_reason'));return redirect()->back()->with('success','Request disapproved.');}catch(\Throwable $e){return redirect()->back()->withInput()->with('error',$this->safeErrorMessage($e,'Request could not be disapproved.'))->with('reject_request_id',$id);}}
 public function release(int $id){$conditions=$this->request->getPost('condition_on_release');try{$this->borrowingService()->release($id,$this->userId(),is_array($conditions)?$conditions:[]);return redirect()->back()->with('success','Equipment release recorded.');}catch(\Throwable $e){return redirect()->back()->with('error',$this->safeErrorMessage($e,'Equipment could not be released.'));}}
 public function recordReturn(int $id){$conditions=$this->request->getPost('condition_on_return');$notes=$this->request->getPost('damage_notes');try{$this->borrowingService()->returnAll($id,$this->userId(),is_array($conditions)?$conditions:[],is_array($notes)?$notes:[]);return redirect()->back()->with('success','Borrowing marked as returned. Stock has been updated.');}catch(\Throwable $e){return redirect()->back()->with('error',$this->safeErrorMessage($e,'Return could not be recorded.'));}}
 public function undoReturn(int $id){try{$this->borrowingService()->undoReturn($id,$this->userId());return redirect()->back()->with('success','Borrowing marked as not yet returned.');}catch(\Throwable $e){return redirect()->back()->with('error',$this->safeErrorMessage($e,'Borrowing could not be updated.'));}}
}
