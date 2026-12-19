<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\Event;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    public function index(Event $event): JsonResponse
    {
        $documents = $event->documents()
            ->with('uploader:id,name')
            ->orderByDesc('created_at')
            ->get();

        return response()->json(['documents' => $documents]);
    }

    public function store(Request $request, Event $event): JsonResponse
    {
        // PHP turns away a file over its own limit before the app sees it.
        $upload = $request->file('file');
        $overLimit = $upload instanceof UploadedFile
            && in_array($upload->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);

        $request->validate([
            'file' => [
                'required',
                'file',
                'mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png',
                'max:'.config('filesystems.max_upload_kb'),
            ],
        ], [
            'file.uploaded' => $overLimit ? Document::tooLargeMessage() : "The file didn't upload completely. Please try again.",
            'file.max' => Document::tooLargeMessage(),
            'file.mimes' => "This kind of file isn't accepted. Use a PDF, Word, Excel, JPG or PNG file.",
        ]);

        $file = $request->file('file');
        $path = $file->store($event->documentsFolder());
        abort_unless($path, 503, 'The file couldn\'t be saved. Please try again.');

        $doc = $event->documents()->create([
            'uploaded_by' => $request->user()->id,
            'file_name' => $file->getClientOriginalName(),
            'file_path' => $path,
            'file_size' => $file->getSize(),
            'mime_type' => $file->getMimeType(),
        ]);

        $doc->load('uploader:id,name');

        return response()->json(['document' => $doc], 201);
    }

    /**
     * On a computer, the file itself. Online, a link to it in the private
     * storage that stops working after five minutes.
     */
    public function download(Document $document): StreamedResponse|JsonResponse
    {
        abort_unless(Storage::exists($document->file_path), 404);
        if (config('filesystems.default') !== 's3') {
            return Storage::download($document->file_path, $document->file_name);
        }

        $name = str_replace(['/', '\\'], '-', $document->file_name);

        return response()->json(['url' => Storage::temporaryUrl($document->file_path, now()->addMinutes(5), [
            'ResponseContentDisposition' => HeaderUtils::makeDisposition('attachment', $name, str_replace('%', '', Str::ascii($name))),
        ])]);
    }

    public function destroy(Document $document): JsonResponse
    {
        Storage::delete($document->file_path);

        $document->delete();

        return response()->json(['message' => 'Document deleted.']);
    }
}
