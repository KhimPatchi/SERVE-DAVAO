<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Message;
use App\Events\MessageDeleted;
use App\Events\MessageSent;
use App\Services\CloudinaryService;
use Illuminate\Http\Request;

class MessageController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Send a new message
     */
    public function store(Request $request, Conversation $conversation)
    {
        $user = auth()->user();
        
        \Log::info('DEBUG: Message submission started', [
            'user_id' => $user->id,
            'convo_id' => $conversation->id,
            'message_length' => strlen($request->input('message', ''))
        ]);

        // Authorization check
        if (!$conversation->isParticipant($user)) {
            \Log::error('DEBUG: Message submission UNAUTHORIZED', [
                'user_id' => $user->id,
                'convo_id' => $conversation->id
            ]);
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        // Validation
        try {
            $request->validate([
                'message' => 'nullable|string|max:2000',
                'attachment' => 'nullable|file|max:10240', // Max 10MB
                'latitude' => 'nullable|numeric|between:-90,90',
                'longitude' => 'nullable|numeric|between:-180,180',
                'location_label' => 'nullable|string|max:150',
                'location_accuracy' => 'nullable|numeric|min:0',
            ]);

            $hasLat = $request->filled('latitude');
            $hasLng = $request->filled('longitude');

            if ($hasLat !== $hasLng) {
                return response()->json([
                    'error' => 'Both latitude and longitude are required together.',
                    'details' => [
                        'coordinates' => ['Both latitude and longitude must be provided together.'],
                    ],
                ], 422);
            }

            $hasLocation = $hasLat && $hasLng;
            $hasMessage = $request->filled('message');
            $hasAttachment = $request->hasFile('attachment');

            if (!$hasMessage && !$hasAttachment && !$hasLocation) {
                return response()->json(['error' => 'Message, attachment, or location is required'], 422);
            }
        } catch (\Illuminate\Validation\ValidationException $ve) {
            \Log::error('DEBUG: Message validation FAILED', ['errors' => $ve->errors()]);
            return response()->json(['error' => 'Validation failed', 'details' => $ve->errors()], 422);
        }

        // Handle Attachment — upload to Cloudinary for persistent cloud storage
        $attachmentPath = null;
        $attachmentType = null;

        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $attachmentType = $file->getMimeType();
            try {
                $cloudinary = app(CloudinaryService::class);
                $attachmentPath = $cloudinary->upload($file, 'attachments');
            } catch (\Exception $e) {
                \Log::error('Cloudinary attachment upload failed', ['error' => $e->getMessage()]);
                return response()->json(['error' => 'File upload failed. Please try again.'], 500);
            }
        }

        // Create message
        $messageText = $hasMessage
            ? $request->input('message')
            : ($hasLocation ? '📍 Shared location' : '');

        $latitude = $hasLocation ? round((float) $request->input('latitude'), 4) : null;
        $longitude = $hasLocation ? round((float) $request->input('longitude'), 4) : null;
        $locationLabel = $hasLocation && $request->filled('location_label')
            ? trim((string) $request->input('location_label'))
            : null;
        $locationAccuracy = $hasLocation && $request->filled('location_accuracy')
            ? round((float) $request->input('location_accuracy'), 2)
            : null;

        try {
            $message = $conversation->messages()->create([
                'user_id' => $user->id,
                'message' => $messageText,
                'attachment' => $attachmentPath,
                'attachment_type' => $attachmentType,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'location_label' => $locationLabel,
                'location_accuracy' => $locationAccuracy,
            ]);
            
            \Log::info('DEBUG: Message created successfully', ['message_id' => $message->id]);

            // Update conversation timestamp
            $conversation->touch();

            // Broadcast message to other participants
            try {
                broadcast(new MessageSent($message))->toOthers();
            } catch (\Exception $be) {
                \Log::warning('DEBUG: Broadcasting failed: ' . $be->getMessage());
            }
        } catch (\Exception $e) {
            \Log::error('DEBUG: Message creation FAILED', ['error' => $e->getMessage()]);
            return response()->json(['error' => 'Failed to save message'], 500);
        }

        // Return message data
        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => [
                    'id' => $message->id,
                    'message' => $message->message,
                    'sender' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'avatar' => $user->avatar ?? $user->google_avatar,
                        'avatar_url' => $user->avatar_url, // Use accessor
                    ],
                    'attachment_url' => $message->attachment_url,
                    'attachment_type' => $message->attachment_type,
                    'latitude' => $message->latitude,
                    'longitude' => $message->longitude,
                    'location_label' => $message->location_label,
                    'location_accuracy' => $message->location_accuracy,
                    'map_url' => $message->map_url,
                    'created_at' => $message->created_at->toISOString(),
                    'formatted_time' => $message->formatted_time,
                ],
            ]);
        }

        return redirect()->route('messages.show', $conversation->id);
    }

    /**
     * Delete a message (soft delete)
     */
    public function destroy(Message $message)
    {
        $user = auth()->user();

        // Only message sender can delete
        if (!$message->belongsToUser($user)) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $messageId = $message->id;
        $conversationId = $message->conversation_id;

        $message->delete();

        try {
            broadcast(new MessageDeleted($messageId, $conversationId))->toOthers();
        } catch (\Exception $be) {
            \Log::warning('DEBUG: MessageDeleted broadcasting failed: ' . $be->getMessage());
        }

        return response()->json(['success' => true]);
    }
}
