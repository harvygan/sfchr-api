<?php
namespace App\Http\Controllers\Pages\Transactions;
use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\TravelPass;
use App\Services\TravelPassPrintService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
class TravelPassController extends Controller {
 public function __construct(private TravelPassPrintService $printService){}
 public function index(){return view('pages.transaction.travel_pass',['branches'=>ComBranch::orderBy('name')->get()]);}
 public function report(){return view('pages.report.travel_pass',['branches'=>ComBranch::orderBy('name')->get()]);}
 public function list(Request $r){$q=TravelPass::select(['id','employee_id','branch_id','operations_manager_employee_id','driver','vehicle_plate','travel_date','status','created_at'])->with(['employee.position','employee.branchDetail','branch','operationsManager'])->latest();if($r->filled('branch_id'))$q->where('branch_id',$r->integer('branch_id'));return response()->json(['data'=>$q->get()]);}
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
