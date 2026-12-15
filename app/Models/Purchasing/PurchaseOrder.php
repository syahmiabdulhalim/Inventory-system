<?php

namespace App\Models\Purchasing;

use App\Mail\PurchaseOrderMail;
use App\Models\Branches\Branch;
use App\Models\User;
use Barryvdh\DomPDF\PDF;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

class PurchaseOrder extends Model
{
    /** status => [label, still expecting goods?] */
    public const STATUSES = [
        'draft' => ['Draft', false],
        'ordered' => ['Ordered', true],
        'partial' => ['Part received', true],
        'received' => ['Received', false],
        'closed' => ['Closed short', false],
        'cancelled' => ['Cancelled', false],
    ];

    protected $fillable = ['supplier_id', 'branch_id', 'user_id', 'status', 'expected_on', 'note', 'ordered_at', 'received_at', 'emailed_at', 'emailed_to', 'chased_at'];

    protected $casts = ['expected_on' => 'date', 'ordered_at' => 'datetime', 'received_at' => 'datetime', 'emailed_at' => 'datetime', 'chased_at' => 'datetime'];

    /** "PO-000042": short enough to say on the phone, the same everywhere. */
    public function number(): string
    {
        return 'PO-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status][0];
    }

    /** Ordered and not all here yet. */
    public function isOpen(): bool
    {
        return self::STATUSES[$this->status][1];
    }

    /** Still waiting for goods after the expected day (shop's dates). */
    public function scopeLate($query)
    {
        return $query->whereIn('status', ['ordered', 'partial'])->whereDate('expected_on', '<', today(config('app.shop_timezone'))->toDateString());
    }

    /** Whole days since the expected day, by the shop's calendar (0 when not late). */
    public function daysLate(): int
    {
        return $this->isLate() ? (int) $this->expected_on->diffInDays(Carbon::parse(today(config('app.shop_timezone'))->toDateString())) : 0;
    }

    public function isLate(): bool
    {
        // Compared as dates in the shop's time zone, not as UTC midnights.
        return $this->isOpen() && $this->expected_on && $this->expected_on->toDateString() < today(config('app.shop_timezone'))->toDateString();
    }

    public function total(): float
    {
        return (float) $this->lines->sum(fn ($line) => $line->quantity * $line->unit_cost);
    }

    /** What a person may see: people kept to their own branch see only its orders. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->when(! $user->seesAllBranches(), fn ($query) => $query->where('branch_id', $user->branch_id ?? 0));
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function files(): HasMany
    {
        return $this->hasMany(PurchaseOrderFile::class)->latest('id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class);
    }

    /** The printable order, for download and for the supplier's email. */
    public function pdf(): PDF
    {
        return \Barryvdh\DomPDF\Facade\Pdf::loadView('purchase-orders.pdf', ['order' => $this->load('supplier', 'branch', 'user', 'lines.product')])
            ->setPaper('a4')->setOption('isFontSubsettingEnabled', true);
    }

    /**
     * Emails the PDF to the supplier, or ($late) asks when a late order comes; replies go to $sender.
     *
     * @return string|null why it was not sent
     */
    public function emailToSupplier(User $sender, bool $late = false): ?string
    {
        $email = $this->supplier->email;
        if (! $email) {
            return "{$this->supplier->name} has no email address. Add one to the supplier, or send the PDF yourself.";
        }
        try {
            Mail::to($email)->send(new PurchaseOrderMail($this, $sender, $late));
        } catch (\Throwable $e) {
            report($e); // the mail server's words stay in the log, not on screen

            return 'The email could not be sent. Check the mail settings (MAIL_ in .env) and try again.';
        }
        $this->forceFill($late ? ['chased_at' => now()] : ['emailed_at' => now(), 'emailed_to' => $email])->save();

        return null;
    }
}
