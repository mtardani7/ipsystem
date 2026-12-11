<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Req;

class ReqDoneController extends Controller
{
    //
    public function index(Request $request)
    {
      return $this->listing($request, false);
    }

    public function form_p4no7(Request $request)
    {
      return $this->listing($request, true);
    }

    private function listing(Request $request, $formP4No7)
    {
      $search = trim((string) $request->input('search', ''));
      $dept = trim((string) $request->input('dept', ''));
      $plant = trim((string) $request->input('plant', ''));
      $type = trim((string) $request->input('type', ''));
      $status = trim((string) $request->input('status', ''));
      $dateFrom = $request->input('date_from');
      $dateTo = $request->input('date_to');
      $validDate = function ($value) {
        if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts)) return false;
        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
      };

      $baseQuery = Req::whereIn('status', ['approved', 'uploaded']);
      if ($formP4No7) $baseQuery->where('type', 'form_p4-no7');
      $query = clone $baseQuery;
      if ($search !== '') {
        $query->where(function ($searchQuery) use ($search) {
          $searchQuery->where('reqby', 'like', '%'.$search.'%')
            ->orWhere('dept', 'like', '%'.$search.'%')
            ->orWhere('plant', 'like', '%'.$search.'%');
          if (ctype_digit($search)) $searchQuery->orWhere('id', (int) $search);
        });
      }
      if ($dept !== '') $query->where('dept', $dept);
      if ($plant !== '') $query->where('plant', $plant);
      if ($type !== '') $query->where('type', $type);
      if (in_array($status, ['approved', 'uploaded'], true)) $query->where('status', $status);
      if ($validDate($dateFrom)) $query->whereDate('date_request', '>=', $dateFrom);
      if ($validDate($dateTo)) $query->whereDate('date_request', '<=', $dateTo);

      $reqs = $query->orderBy('status', 'asc')->orderBy('date_request', 'desc')
        ->paginate(20)->appends($request->query());
      $filterOptions = [
        'departments' => (clone $baseQuery)->whereNotNull('dept')->distinct()->orderBy('dept')->pluck('dept'),
        'plants' => (clone $baseQuery)->whereNotNull('plant')->distinct()->orderBy('plant')->pluck('plant'),
      ];
      $title = $formP4No7 ? 'Done Request Form P4 No.7' : 'Done Request All';
      return view('request/req_done', compact(
        'reqs', 'title', 'formP4No7', 'search', 'dept', 'plant', 'type', 'status', 'dateFrom', 'dateTo', 'filterOptions'
      ));
    }

    public function uploaded($id)
    {
      $req = Req::find($id);
      $req->status = 'uploaded';
      $req->save();
      return redirect()->route('done_req');
    }
}
