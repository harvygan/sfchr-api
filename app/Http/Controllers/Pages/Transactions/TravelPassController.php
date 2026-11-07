<?php
namespace App\Http\Controllers\Pages\Transactions;
use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\TravelPass;
use App\Services\TravelPassPrintService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
class TravelPassController extends Controller {
 public function __construct(private TravelPassPrintService $printService){}
 public function index(){return view('pages.transaction.travel_pass',['branches'=>ComBranch::orderBy('name')->get(['id','name']),'departments'=>DepartmentModel::orderBy('name')->get(['id','combranch','name'])]);}
 public function report(){return view('pages.report.travel_pass',['branches'=>ComBranch::orderBy('name')->get(['id','name']),'departments'=>DepartmentModel::orderBy('name')->get(['id','combranch','name'])]);}
 public function list(Request $r){
  $validated=$r->validate([
   'from'=>['nullable','date'],'to'=>['nullable','date','after_or_equal:from'],
   'status'=>['nullable','in:pending,approved,rejected'],
   'branch_id'=>['nullable','integer','exists:combranch,id'],
   'department_id'=>['nullable','integer','exists:comoffice,id'],
  ]);
  $q=TravelPass::select(['id','employee_id','branch_id','operations_manager_employee_id','driver','vehicle_plate','travel_date','status','created_at'])->with(['employee.position','employee.branchDetail','branch','operationsManager'])->latest();
  if(!empty($validated['from']))$q->whereDate('travel_date','>=',$validated['from']);
  if(!empty($validated['to']))$q->whereDate('travel_date','<=',$validated['to']);
  if(!empty($validated['status']))$q->where('status',$validated['status']);
  if(!empty($validated['branch_id']))$q->where('branch_id',(int)$validated['branch_id']);
  if(!empty($validated['department_id']))$q->whereHas('employee',fn($employeeQuery)=>$employeeQuery->where('dept',(int)$validated['department_id']));
  return response()->json(['data'=>$q->get()]);
 }
 public function print(int $id){return view('pages.employee_page.filling.travel_pass.print',$this->printService->payload(TravelPass::findOrFail($id)));}
 public function printSettings(Request $r){return response()->json(['data'=>$this->printService->settings($r->validate(['branch_id'=>'required|integer|exists:combranch,id'])['branch_id'])]);}
  public function savePrintSettings(Request $r){
        $v=$r->validate([
            'branch_id'=>'required|integer|exists:combranch,id',
            'template_type'=>'required|in:template_a,template_b',
            'company_name'=>'nullable|string|max:255',
            'company_address'=>'nullable|string|max:500',
            'company_contact'=>'nullable|string|max:255',
            'company_email'=>'nullable|email|max:255',
            'show_logo'=>'nullable|boolean',
            'verified_by_name'=>'nullable|string|max:255',
            'verified_by_position'=>'nullable|string|max:255',
            'approved_by_name'=>'nullable|string|max:255',
            'approved_by_position'=>'nullable|string|max:255',
            'noted_by_name'=>'nullable|string|max:255',
            'noted_by_position'=>'nullable|string|max:255'
        ]);
        $id=$v['branch_id'];
        unset($v['branch_id']);
        $v['show_logo']=$r->boolean('show_logo');
        return response()->json([
            'status'=>true,
            'message'=>'Travel pass print settings saved.',
            'data'=>$this->printService->save($id,$v,Auth::id())
        ]);
    }
}
