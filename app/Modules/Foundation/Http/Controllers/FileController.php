<?php

namespace App\Modules\Foundation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Models\File;
use App\Modules\Foundation\Services\Attachables;
use App\Modules\Foundation\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Upload, view and remove the files that records own. Access follows the owning record's own permissions. */
class FileController extends Controller
{
    use ResolvesCompany;

    public function __construct(private Attachables $types) {}

    public function store(Request $request): RedirectResponse
    {
        $company = $this->company();
        $data = $request->validate([
            'type' => ['required', Rule::in($this->types->aliases())], 'id' => ['required', 'integer'],
            'collection' => ['required', Rule::in([File::IMAGE, File::DOCUMENTS])],
        ]);
        $request->validate([
            'file' => $data['collection'] === File::IMAGE
                ? ['required', 'file', 'mimes:jpg,jpeg,png,webp,gif', 'max:4096']
                : ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx,csv,txt', 'max:10240'],
        ]);
        $owner = $this->types->find($data['type'], (int) $data['id']) ?? abort(404);
        abort_unless($request->user()?->can($this->types->managePermission($data['type']) ?? ''), 403);

        $upload = $request->file('file') ?? abort(422);
        $path = $upload->store("files/{$company->id}", 'local');
        if ($data['collection'] === File::IMAGE) {
            // One picture per record: the new one replaces the old.
            foreach (File::where(['attachable_type' => $data['type'], 'attachable_id' => $owner->getKey(), 'collection' => File::IMAGE])->get() as $old) {
                Storage::disk($old->disk)->delete($old->path);
                $old->delete();
            }
        }
        File::create([
            'company_id' => $company->id, 'attachable_type' => $data['type'], 'attachable_id' => $owner->getKey(), 'collection' => $data['collection'],
            'disk' => 'local', 'path' => $path, 'name' => $upload->getClientOriginalName(), 'mime' => $upload->getClientMimeType(), 'size' => $upload->getSize(), 'uploaded_by' => $request->user()->id,
        ]);
        Toast::success($data['collection'] === File::IMAGE ? 'Picture saved.' : 'File uploaded.');

        return back();
    }

    public function show(Request $request, File $file): StreamedResponse
    {
        abort_unless($request->user()?->can($this->types->viewPermission($file->attachable_type) ?? ''), 403);

        return Storage::disk($file->disk)->response($file->path, $file->name, ['Content-Type' => $file->mime ?? 'application/octet-stream']);
    }

    public function destroy(Request $request, File $file): RedirectResponse
    {
        abort_unless($request->user()?->can($this->types->managePermission($file->attachable_type) ?? ''), 403);
        Storage::disk($file->disk)->delete($file->path);
        $file->delete();
        Toast::success('File removed.');

        return back();
    }
}
