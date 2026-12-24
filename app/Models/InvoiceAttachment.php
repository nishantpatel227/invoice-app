<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A file sent along with an invoice. On the private disk, under the invoice's own folder.
 *
 * @property string $name
 * @property string $path
 * @property int $size
 */
class InvoiceAttachment extends Model
{
    protected $fillable = ['invoice_id', 'user_id', 'name', 'path', 'size'];

    protected $hidden = ['path'];

    protected $casts = ['size' => 'integer'];

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class)->withTrashed();
    }

    /** Always a download, never opened as a page on our own address. */
    public function download(): StreamedResponse
    {
        abort_unless(Storage::disk('local')->exists($this->path), 404);

        return Storage::disk('local')->download($this->path, $this->name, [
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => 'sandbox',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
