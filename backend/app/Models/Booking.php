<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A department's request for a venue. While it's a "pencil" it holds the slot;
 * a waitlisted one holds nothing. The line is in the order people joined.
 */
class Booking extends Model
{
    // Still needs something to happen.
    public const OPEN = ['pencil', 'waitlisted'];

    protected $fillable = [
        'user_id', 'department_id', 'venue_id', 'venue_details', 'name', 'description',
        'event_date', 'end_date', 'event_time', 'end_time',
        'status', 'reason', 'answered_by', 'answered_at', 'event_id', 'changes_event_id',
    ];

    protected function casts(): array
    {
        return [
            'event_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'answered_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function answerer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'answered_by');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function changes(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'changes_event_id');
    }

    public function scopeStatus(Builder $query, string ...$status): void
    {
        $query->whereIn('status', $status);
    }

    /**
     * In the order they were sent. The id can't say that: the online database
     * gives each of its servers its own numbers.
     */
    public function scopeOldestFirst(Builder $query): void
    {
        $query->orderBy('created_at')->orderBy('id');
    }

    // "University Hall Stage", the way an event shows its place.
    public function getLocationAttribute(): string
    {
        return trim("{$this->venue?->name} {$this->venue_details}");
    }

    public function hasStarted(): bool
    {
        return Event::startsAt($this->event_date, $this->event_time)->isPast();
    }

    /**
     * The same slot as an unsaved event, so one set of overlap rules covers
     * both. It's named by department only: what it's for stays private.
     */
    public function asEvent(): Event
    {
        $event = new Event([
            'name' => "Pencil booked by {$this->department->label()}",
            'department' => $this->department->label(),
            'status' => 'upcoming',
            ...$this->only(['venue_id', 'venue_details', 'event_date', 'end_date', 'event_time', 'end_time']),
        ]);
        $event->booking_id = $this->id;
        $event->booked_for = $this->department_id;
        $event->title = $this->name;

        return $event->setRelation('venue', $this->venue);
    }
}
