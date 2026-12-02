<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{CatalogImport, CatalogImportRow, CatalogSourceOffer};
use App\Services\{CatalogCsvNormalizer, CatalogImportService};
use Illuminate\Http\Request;

class CatalogImportController extends Controller
{
    public function index()
    {
        return $this->successResponse(['batches'=>CatalogImport::latest()->limit(30)->get(),'demo_enabled'=>app()->environment(['local','testing']),
            'offers'=>CatalogSourceOffer::count(),'review'=>CatalogSourceOffer::where('needs_review',true)->count(),'demos'=>CatalogSourceOffer::whereNotNull('demo_listing_id')->count()]);
    }

    public function template()
    {
        return $this->successResponse(['headers'=>CatalogCsvNormalizer::HEADERS]);
    }

    public function preview(Request $request, CatalogImportService $service)
    {
        $request->validate(['file'=>['required','file','max:8192']]);
        $file = $request->file('file');
        return $this->successResponse($service->preview(file_get_contents($file->getRealPath()),$file->getClientOriginalName(),$request->user()->user_id));
    }

    public function show(Request $request, string $id)
    {
        $request->validate(['status'=>'nullable|in:READY,REVIEW,INVALID','q'=>'nullable|string|max:200','page'=>'nullable|integer|min:1']);
        $batch = CatalogImport::findOrFail($id);
        $query = $batch->rows()->with('offer')->orderBy('row_number');
        if ($request->filled('status')) $query->where('status',$request->string('status')->toString());
        if ($request->filled('q')) {
            $q = $request->string('q')->toString();
            $query->where(function ($query) use ($q) { $query->where('normalized_data->title','like','%'.$q.'%')->orWhere('row_number',ctype_digit($q)?(int)$q:-1); });
        }
        $rows = $query->paginate(25);
        $rows->getCollection()->transform(function ($row) {
            $data = $row->toArray(); $data['raw_data'] = null;
            $data['demo_listing_id'] = $row->offer?->demo_listing_id; unset($data['offer']);
            return $data;
        });
        return $this->successResponse(['batch'=>$batch,'rows'=>$rows]);
    }

    public function row(string $id)
    {
        return $this->successResponse(CatalogImportRow::findOrFail($id));
    }

    public function commit(Request $request, string $id, CatalogImportService $service)
    {
        $data = $request->validate(['sha256'=>'required|string|size:64','confirm'=>'required|accepted']);
        return $this->successResponse($service->commit($id,$data['sha256']));
    }

    public function demos(Request $request, string $id, CatalogImportService $service)
    {
        $data = $request->validate(['confirm'=>'required|accepted','offer_ids'=>'nullable|array|max:2000','offer_ids.*'=>'uuid']);
        return $this->successResponse($service->demos($id,$data['offer_ids']??null,$request->user()->user_id));
    }

    public function offers(Request $request)
    {
        $request->validate(['q'=>'nullable|string|max:200','availability'=>'nullable|in:IN_STOCK,OUT_OF_STOCK,PREORDER,UNKNOWN','review'=>'nullable|in:0,1','page'=>'nullable|integer|min:1']);
        $query = CatalogSourceOffer::query()->orderBy('title');
        if ($request->filled('q')) $query->where('title','like','%'.$request->string('q')->toString().'%');
        if ($request->filled('availability')) $query->where('availability',$request->string('availability')->toString());
        if ($request->filled('review')) $query->where('needs_review',$request->boolean('review'));
        return $this->successResponse($query->paginate(25));
    }
}
