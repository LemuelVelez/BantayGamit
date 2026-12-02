<?php
namespace App\Controllers;
class BorrowingsController extends BaseController {
 public function index(){
    try{$this->borrowingService()->refreshOverdue();}catch(\Throwable){}
    $filters=['q'=>(string)$this->request->getGet('q'),'return_status'=>(string)$this->request->getGet('return_status')];
    $page=$this->repository()->borrowingsPage($this->role(),$this->userId(),$filters,$this->page(),20);
    $itemsByRequest=[];
    if($this->role()!=='borrower') foreach($page['rows'] as $r) if(in_array($r['status'],['released','overdue'],true)) $itemsByRequest[$r['id']]=$this->repository()->borrowRequestItems((int)$r['id']);
    return view('borrowings/index',['title'=>$this->role()==='borrower'?'Borrowed Equipment':'Borrowings','rows'=>$page['rows'],'history'=>false,'itemsByRequest'=>$itemsByRequest,'pagerLinks'=>$this->pagerLinks($page['page'],20,$page['total']),'total'=>$page['total']]);
 }
 public function history(){$rows=array_values(array_filter($this->repository()->borrowRequests('borrower',$this->userId()),fn($r)=>in_array($r['status'],['returned','rejected','cancelled'],true)));return view('borrowings/index',['title'=>'Borrowing History','rows'=>$rows,'history'=>true]);}
}
