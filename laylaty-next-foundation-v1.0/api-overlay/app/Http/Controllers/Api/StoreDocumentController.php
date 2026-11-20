<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\StoreDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class StoreDocumentController extends Controller
{
    private function ensureOwner(Request $request, Store $store): void
    {
        // Ownership of sensitive company papers is stricter than the manager role.
        abort_unless((int) $store->owner_id === (int) $request->user()->id, 404);
    }

    public function index(Request $request, Store $store): JsonResponse
    {
        $this->ensureOwner($request, $store);
        return response()->json($store->documents()->select([
            'id','store_id','document_type','original_name','mime_type','size_bytes','review_status','created_at'
        ])->latest()->get());
    }

    public function store(Request $request, Store $store): JsonResponse
    {
        $this->ensureOwner($request, $store);
        abort_unless(in_array($store->status, ['pending', 'rejected'], true), 409);
        $data = $request->validate([
            'document_type' => ['required', Rule::in(['commercial_registration', 'freelance_certificate'])],
            'document' => ['required','file','mimes:pdf,jpg,jpeg,png','max:5120'],
        ]);
        $file = $data['document'];
        // The local disk is private: never expose uploaded files via public/storage.
        $path = $file->store("merchant-documents/{$store->id}", 'local');
        if (!is_string($path) || $path === '') abort(500, 'تعذر حفظ المستند.');
        try {
            $record = StoreDocument::create([
                'store_id' => $store->id, 'uploaded_by' => $request->user()->id,
                'document_type' => $data['document_type'],
                'original_name' => mb_substr(basename($file->getClientOriginalName()), 0, 255),
                'storage_path' => $path, 'mime_type' => $file->getMimeType(),
                'size_bytes' => $file->getSize(), 'review_status' => 'pending',
            ]);
        } catch (Throwable $error) {
            Storage::disk('local')->delete($path);
            throw $error;
        }
        return response()->json($record, 201);
    }

    public function download(Request $request, Store $store, StoreDocument $document): StreamedResponse
    {
        $this->ensureOwner($request, $store);
        abort_unless((int) $document->store_id === (int) $store->id, 404);
        abort_unless(Storage::disk('local')->exists($document->storage_path), 404);
        // Do not trust an uploaded filename as a Content-Disposition header.
        return Storage::disk('local')->download($document->storage_path, 'store-document-'.$document->id);
    }
}
