<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\InvoiceAttachment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Files that go with an invoice: a photo, contract or timesheet. */
class InvoiceAttachmentController extends Controller
{
    public function store(Request $request, Invoice $invoice)
    {
        Gate::authorize('update', $invoice);

        $extensions = implode(',', config('attachments.extensions'));
        $request->validate([
            // A CSV looks like plain text from the inside, so txt is allowed there but not as a file ending
            'file' => ['required', 'file', "extensions:{$extensions}", "mimes:{$extensions},txt", 'max:'.config('attachments.max_total_kb')],
        ], [
            'file.extensions' => 'Choose a PDF, photo, Word, Excel or CSV file.',
            'file.mimes' => 'Choose a PDF, photo, Word, Excel or CSV file.',
            'file.max' => 'Files on an invoice can be 10 MB together.',
            'file.uploaded' => 'That file didn’t upload. Files on an invoice can be 10 MB together.',
        ]);
        $file = $request->file('file');

        DB::transaction(function () use ($request, $invoice, $file) {
            Invoice::whereKey($invoice->id)->lockForUpdate()->first();
            if ($invoice->attachments()->count() >= config('attachments.max_files')) {
                throw ValidationException::withMessages(['file' => 'An invoice can have up to 5 files. Remove one first.']);
            }
            if ($invoice->attachments()->sum('size') + $file->getSize() > config('attachments.max_total_kb') * 1024) {
                throw ValidationException::withMessages(['file' => 'Files on an invoice can be 10 MB together.']);
            }

            $path = $file->store($invoice->attachmentFolder(), 'local');
            if (! $path) {
                throw ValidationException::withMessages(['file' => 'That file couldn’t be saved. Please try again.']);
            }
            $invoice->attachments()->create([
                'user_id' => $request->user()->id,
                'name' => mb_substr(preg_replace('/[^\w.\- ]+/u', '_', $file->getClientOriginalName()) ?: 'file', -200),
                'path' => $path,
                'size' => $file->getSize(),
            ]);
        });
        $this->toast('File added.');

        return back();
    }

    public function show(Invoice $invoice, InvoiceAttachment $attachment)
    {
        Gate::authorize('view', $invoice);

        return $attachment->download();
    }

    public function destroy(Invoice $invoice, InvoiceAttachment $attachment)
    {
        Gate::authorize('update', $invoice);

        $attachment->delete();
        Storage::disk('local')->delete($attachment->path);
        $this->toast('File removed.');

        return back();
    }
}
