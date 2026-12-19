<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\UploadedFile;

class Document extends Model
{
    use HasFactory;

    protected $fillable = [
        'event_id',
        'uploaded_by',
        'file_name',
        'file_path',
        'file_size',
        'mime_type',
    ];

    protected $hidden = ['file_path'];

    /**
     * The app's own limit, or PHP's if this computer allows less (it starts at
     * 2 MB unless the app raised it).
     */
    public static function maxUploadMb(): int
    {
        $bytes = min(config('filesystems.max_upload_kb') * 1024, UploadedFile::getMaxFilesize());

        return max(1, (int) floor($bytes / 1048576));
    }

    public static function tooLargeMessage(): string
    {
        return 'This file is larger than '.self::maxUploadMb().' MB.';
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
