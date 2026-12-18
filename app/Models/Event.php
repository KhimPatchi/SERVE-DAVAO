<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class Event extends Model
{
    use HasFactory;

    protected $fillable = [
        'title', 'description', 'image', 'date', 'end_time', 'location',
        'latitude', 'longitude', 'target_radius',
        'required_volunteers', 'current_volunteers',
        'organizer_id', 'organizer_name', 'status', 'skills_preferred'
    ];

    protected $casts = [
        'date'          => 'datetime',
        'end_time'      => 'datetime',
        'latitude'      => 'float',
        'longitude'     => 'float',
        'target_radius' => 'float',
    ];

    protected $appends = ['image_url'];

    protected $attributes = [
        'status' => 'pending',
    ];

    // RELATIONSHIPS
    public function organizer()
    {
        return $this->belongsTo(User::class, 'organizer_id');
    }

    public function volunteers()
    {
        return $this->hasMany(EventVolunteer::class);
    }

    public function updates()
    {
        return $this->hasMany(EventUpdate::class);
    }

    public function permits()
    {
        return $this->hasMany(OrganizerPermit::class, 'event_id');
    }

    public function audits()
    {
        return $this->morphMany(Audit::class, 'auditable');
    }

    /**
     * Get users who are registered as volunteers for this event
     */
    public function registeredVolunteers()
    {
        return $this->belongsToMany(User::class, 'event_volunteers', 'event_id', 'volunteer_id')
                    ->wherePivot('status', 'registered')
                    ->withTimestamps();
    }

    // MESSAGING RELATIONSHIP
    public function conversation()
    {
        return $this->hasOne(Conversation::class)->where('type', 'event_group');
    }

    public function createOrGetConversation(): Conversation
    {
        if ($this->conversation) {
            return $this->conversation;
        }

        return Conversation::createEventConversation($this);
    }

    // REGISTRATION METHODS
    public function isRegistered($userId = null)
    {
        if (!$userId && auth()->check()) {
            $userId = auth()->id();
        }
        
        if (!$userId) {
            return false;
        }

        return $this->volunteers()
                    ->where('volunteer_id', $userId)
                    ->where('status', 'registered')
                    ->exists();
    }

    /**
     * Check whether a user participated (registered or attended) in this event.
     */
    public function hasParticipatedIn($userId = null): bool
    {
        if (!$userId && auth()->check()) {
            $userId = auth()->id();
        }

        if (!$userId) {
            return false;
        }

        return $this->volunteers()
                    ->where('volunteer_id', $userId)
                    ->whereIn('status', ['registered', 'attended'])
                    ->exists();
    }

    public function isOrganizer($userId = null)
    {
        if (!$userId && auth()->check()) {
            $userId = auth()->id();
        }
        
        if (!$userId) {
            return false;
        }

        return $this->organizer_id == $userId;
    }

    // =========================================================================
    // FIXED TIME VALIDATION METHODS
    // =========================================================================

    /**
     * Check if event has started (timezone-aware)
     */
    public function hasStarted()
    {
        $now = Carbon::now(config('app.timezone'));
        $eventTime = $this->date->copy()->setTimezone(config('app.timezone'));
        return $now->gte($eventTime);
    }

    /**
     * Check if event has ended (timezone-aware)
     * Uses stored end_time if available, otherwise defaults to 8-hour duration.
     */
    public function hasEnded($eventDurationHours = 8)
    {
        $now = Carbon::now(config('app.timezone'));

        if ($this->end_time) {
            $endTime = $this->end_time->copy()->setTimezone(config('app.timezone'));
        } else {
            $endTime = $this->date->copy()->setTimezone(config('app.timezone'))->addHours($eventDurationHours);
        }

        return $now->gte($endTime);
    }

    /**
     * Check if event is currently ongoing
     */
    public function isOngoing()
    {
        return $this->hasStarted() && !$this->hasEnded();
    }

    /**
     * Check if event can be joined (comprehensive check)
     */
    public function canBeJoined($userId = null)
    {
        $userId = $userId ?? auth()->id();
        
        if (!$userId) {
            return false;
        }
        
        // DEBUG: Log the validation steps
        \Log::info("canBeJoined Check for Event {$this->id}:", [
            'isActive' => $this->isActive(),
            'hasStarted' => $this->hasStarted(),
            'hasEnded' => $this->hasEnded(),
            'isFull' => $this->isFull(),
            'isRegistered' => $this->isRegistered($userId),
            'isOrganizer' => $this->isOrganizer($userId),
            'current_time' => now()->toDateTimeString(),
            'event_time' => $this->date->toDateTimeString(),
        ]);
        
        return $this->isActive() 
            && !$this->hasStarted()  // ← THIS IS THE KEY FIX
            && !$this->hasEnded()
            && !$this->isFull()
            && !$this->isRegistered($userId)
            && !$this->isOrganizer($userId);
    }

    /**
     * Check if user can leave the event
     */
    public function canBeLeft($userId = null)
    {
        $userId = $userId ?? auth()->id();
        
        if (!$userId) {
            return false;
        }
        
        return $this->isRegistered($userId)
            && !$this->hasStarted()
            && !$this->hasEnded();
    }

    // =========================================================================
    // FIXED STATUS METHODS
    // =========================================================================

    /**
     * FIXED: Timezone-aware status calculation
     */
    public function getCurrentStatusAttribute()
    {
        $now = Carbon::now(config('app.timezone'));
        $eventTime = $this->date->copy()->setTimezone(config('app.timezone'));
        
        // If manually set to completed, cancelled, or rejected, respect that
        if (in_array($this->status, ['completed', 'cancelled', 'rejected'])) {
            return $this->status;
        }
        
        // If event has ended, mark as completed
        if ($this->hasEnded()) {
            return 'completed';
        }
        
        // If event has started but not ended, it's ongoing
        if ($this->hasStarted()) {
            return 'active'; // Keep as active but should show as ongoing in UI
        }
        
        // Otherwise return the original status
        return $this->status;
    }

    /**
     * FIXED: Direct timezone-aware active check
     */
    public function isActive(): bool 
    { 
        $now = Carbon::now(config('app.timezone'));
        $eventTime = $this->date->copy()->setTimezone(config('app.timezone'));
        
        return $this->status === 'active' && $now->lt($eventTime);
    }

    public function shouldBeCompleted()
    {
        return $this->hasEnded();
    }

    public function updateStatusBasedOnDates()
    {
        if ($this->shouldBeCompleted() && $this->status !== 'completed') {
            $this->update(['status' => 'completed']);
            return true;
        }
        
        return false;
    }

    public function isFull(): bool { 
        return $this->current_volunteers >= $this->required_volunteers; 
    }
    
    public function isPending(): bool { 
        return $this->status === 'pending'; 
    }
    
    public function isCompleted(): bool {
        return $this->current_status === 'completed';
    }

    // =========================================================================
    // ACCESSORS
    // =========================================================================

    /**
     * Get event image URL (Accessor: $event->image_url)
     */
    public function getImageUrlAttribute(): string
    {
        if (!$this->image || str_starts_with($this->image, 'php') || str_contains($this->image, 'tmp')) {
            return asset('images/default-event.svg');
        }

        if (str_starts_with($this->image, 'http://') || str_starts_with($this->image, 'https://')) {
            return $this->image;
        }

        $path = str_starts_with($this->image, 'storage/') ? $this->image : 'storage/' . $this->image;
        return asset($path);
    }

    /**
     * Get human-readable time until event
     */
    public function getTimeUntilEventAttribute()
    {
        $now = Carbon::now(config('app.timezone'));
        $eventTime = $this->date->copy()->setTimezone(config('app.timezone'));
        
        if ($this->isOngoing()) {
            return 'Ongoing';
        } elseif ($eventTime->isToday()) {
            return 'Today at ' . $eventTime->format('g:i A');
        } elseif ($eventTime->isFuture()) {
            return 'in ' . $eventTime->diffForHumans($now, ['syntax' => Carbon::DIFF_ABSOLUTE]);
        } else {
            return $eventTime->diffForHumans();
        }
    }

    // =========================================================================
    // SCOPES
    // =========================================================================

    public function scopeActive($query) { 
        return $query->where('status', 'active')
                    ->where('date', '>', now());
    }
    
    public function scopePending($query) { 
        return $query->where('status', 'pending'); 
    }
    
    public function scopeCompleted($query) {
        return $query->where(function($q) {
            $q->where('status', 'completed')
              ->orWhere('date', '<', now()->subHours(8)); // Events that ended 8+ hours ago
        });
    }
    
    public function scopeUpcoming($query) {
        return $query->where('status', 'active')
                    ->where('date', '>', now());
    }

    public function scopeAllActive($query) {
        return $query->where('status', 'active');
    }

    public function scopeJoinable($query, $userId = null)
    {
        $userId = $userId ?? auth()->id();
        $now = Carbon::now(config('app.timezone'));
        
        return $query->where('status', 'active')
                    ->where('date', '>', $now) // Only future events
                    ->where('current_volunteers', '<', 'required_volunteers')
                    ->whereDoesntHave('volunteers', function($q) use ($userId) {
                        $q->where('volunteer_id', $userId)
                          ->where('status', 'registered');
                    })
                    ->where('organizer_id', '!=', $userId);
    }
    // Add to your Event.php model in the ACCESSORS section:

/**
 * Check if event is happening right now (ongoing)
 */
public function getIsOngoingAttribute()
{
    $now = Carbon::now(config('app.timezone'));
    $eventTime = $this->date->copy()->setTimezone(config('app.timezone'));
    
    return $eventTime->isToday() && 
           $now->between($eventTime->copy()->startOfDay(), $eventTime->copy()->endOfDay());
}

/**
 * Check if event is upcoming (future)
 */
public function getIsUpcomingAttribute()
{
    return $this->date->isFuture();
}

/**
 * Check if event is completed (past)
 */
public function getIsCompletedAttribute()
{
    return $this->date->isPast();
}

}