@extends('layouts.sidebar.sidebar')

@section('content')

<style>
/* ── Avatar images — never resize their container ── */
#chat-root img {
    display: block;
    max-width: 100%;
    max-height: 100%;
}
/* ── Rigid Avatar Constraints to bypass Tailwind compile failures ── */
.avatar-sidebar-outer {
    width: 44px !important;
    height: 44px !important;
    min-width: 44px !important;
    min-height: 44px !important;
    max-width: 44px !important;
    max-height: 44px !important;
    flex-shrink: 0 !important;
}
.avatar-sidebar-inner {
    width: 44px !important;
    height: 44px !important;
    min-width: 44px !important;
    min-height: 44px !important;
    max-width: 44px !important;
    max-height: 44px !important;
    border-radius: 9999px !important;
    overflow: hidden !important;
}
.avatar-sidebar-img {
    width: 100% !important;
    height: 100% !important;
    min-width: 100% !important;
    min-height: 100% !important;
    max-width: 100% !important;
    max-height: 100% !important;
    object-fit: cover !important;
    display: block !important;
}

.avatar-header-outer {
    width: 40px !important;
    height: 40px !important;
    min-width: 40px !important;
    min-height: 40px !important;
    max-width: 40px !important;
    max-height: 40px !important;
    flex-shrink: 0 !important;
}
.avatar-header-inner {
    width: 40px !important;
    height: 40px !important;
    min-width: 40px !important;
    min-height: 40px !important;
    max-width: 40px !important;
    max-height: 40px !important;
    border-radius: 9999px !important;
    overflow: hidden !important;
}
.avatar-header-img {
    width: 100% !important;
    height: 100% !important;
    min-width: 100% !important;
    min-height: 100% !important;
    max-width: 100% !important;
    max-height: 100% !important;
    object-fit: cover !important;
    display: block !important;
}

.avatar-bubble-outer {
    width: 32px !important;
    height: 32px !important;
    min-width: 32px !important;
    min-height: 32px !important;
    max-width: 32px !important;
    max-height: 32px !important;
    flex-shrink: 0 !important;
}
.avatar-bubble-img {
    width: 32px !important;
    height: 32px !important;
    min-width: 32px !important;
    min-height: 32px !important;
    max-width: 32px !important;
    max-height: 32px !important;
    border-radius: 9999px !important;
    object-fit: cover !important;
    display: block !important;
}
/* ── Scrollbars ─────────────────────────────────── */
.chat-scroll::-webkit-scrollbar          { width: 4px; }
.chat-scroll::-webkit-scrollbar-track   { background: transparent; }
.chat-scroll::-webkit-scrollbar-thumb   { background: #e2e8f0; border-radius: 99px; }
.chat-scroll::-webkit-scrollbar-thumb:hover { background: #cbd5e1; }

/* ── Message background ─────────────────────────── */
#msg-body {
    background-color: #f8fafc;
    background-image: radial-gradient(circle, #dde4ed 1px, transparent 1px);
    background-size: 22px 22px;
}

/* ── Bubble shapes ──────────────────────────────── */
.bbl-out { border-radius: 16px 16px 4px 16px; }
.bbl-in  { border-radius: 16px 16px 16px 4px; }

/* ── New-message slide-up ───────────────────────── */
@keyframes slideUp {
    from { opacity: 0; transform: translateY(8px); }
    to   { opacity: 1; transform: translateY(0); }
}
.msg-new { animation: slideUp 0.2s ease-out both; }

/* ── Online pulse ───────────────────────────────── */
@keyframes onlinePulse {
    0%,100% { box-shadow: 0 0 0 0 rgba(16,185,129,.4); }
    50%      { box-shadow: 0 0 0 4px rgba(16,185,129,0); }
}
.online-dot { animation: onlinePulse 2s ease-in-out infinite; }

/* ── Spinner ────────────────────────────────────── */
@keyframes spinMe { to { transform: rotate(360deg); } }
.spin-icon { animation: spinMe .7s linear infinite; }

/* ── Date separator pill ────────────────────────── */
.date-sep-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 11px;
    font-weight: 600;
    color: #64748b;
    background: rgba(255,255,255,0.92);
    border: 1px solid #e2e8f0;
    border-radius: 999px;
    padding: 3px 12px;
    box-shadow: 0 1px 4px rgba(0,0,0,0.06);
    backdrop-filter: blur(4px);
    letter-spacing: .03em;
}

.date-sep-passed {
    background: rgba(241, 245, 249, 0.5) !important;
    border: 1px solid rgba(226, 232, 240, 0.4) !important;
    color: #94a3b8 !important;
    box-shadow: none !important;
}

/* ── Active conversation item ───────────────────── */
.conv-link.is-active {
    background: linear-gradient(135deg,#eff6ff,#eef2ff);
    border-color: #bfdbfe !important;
}
.conv-link:not(.is-active):hover { background: #f8fafc; }

/* ── Cloak ──────────────────────────────────────── */
[x-cloak] { display: none !important; }

/* ── Telegram-style Message Flashing ──────────────── */
.msg-flash {
    animation: flashHighlight 2.5s ease-out;
}
@keyframes flashHighlight {
    0% {
        background-color: rgba(254, 243, 199, 0.95) !important;
        box-shadow: 0 0 0 2px rgba(252, 211, 77, 0.8) !important;
        border-radius: 8px;
    }
    100% {
        background-color: transparent;
        box-shadow: 0 0 0 0 transparent;
    }
}
</style>

{{-- ════════════════════════════════════════════════
     COMPONENT ROOT — Alpine.js binding here
     ════════════════════════════════════════════════ --}}
@php
    $eventLocationPayload = null;
    if (isset($activeConversation) && $activeConversation->event && $activeConversation->event->latitude !== null && $activeConversation->event->longitude !== null) {
        $eventLocationPayload = [
            'latitude' => round((float) $activeConversation->event->latitude, 4),
            'longitude' => round((float) $activeConversation->event->longitude, 4),
            'label' => \Illuminate\Support\Str::limit($activeConversation->event->location ?: 'Event venue', 150, ''),
        ];
    }
@endphp
<div id="chat-root"
     class="flex h-[85vh] min-h-[540px] bg-white rounded-2xl shadow-xl border border-slate-200/60 overflow-hidden"
     x-data="chatApp()" x-init="init()"
     data-messages="{{ json_encode($messages instanceof \Illuminate\Pagination\LengthAwarePaginator ? $messages->items() : $messages) }}"
     data-conversation-id="{{ json_encode($activeConversation->id ?? null) }}"
     data-auth-id="{{ json_encode(auth()->id()) }}"
     data-send-route="{{ isset($activeConversation) ? route('messages.send', ':id') : '' }}"
     data-all-messages-route="{{ isset($activeConversation) ? route('messages.all-messages', ':id') : '' }}"
     data-delete-route="{{ isset($activeConversation) ? route('messages.delete', ':id') : '' }}"
     data-approximate-location-route="{{ route('messages.approximate-location') }}"
     data-event-location="{{ json_encode($eventLocationPayload) }}"
     data-csrf="{{ csrf_token() }}">

    {{-- ══════════════════════════════════════════
         LEFT: SIDEBAR / CONVERSATION LIST
         ══════════════════════════════════════════ --}}
    <aside class="flex flex-col w-full lg:w-72 bg-white border-r border-slate-200/60
                  {{ isset($activeConversation) ? 'hidden lg:flex' : 'flex' }} shrink-0">

        {{-- Sidebar header --}}
        <div class="px-4 pt-5 pb-4 border-b border-slate-100 shrink-0">
            <div class="flex items-center justify-between mb-3">
                <h1 class="text-xl font-extrabold text-emerald-600 tracking-tight">Messages</h1>
                
            </div>
            {{-- Search --}}
            <div class="relative">
                <i class="bi bi-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                <input id="sidebar-search" type="text" placeholder="Search conversations…"
                       class="w-full bg-slate-100 rounded-xl py-2 pl-8 pr-3 text-sm text-slate-800
                              placeholder-slate-400 outline-none focus:ring-2 focus:ring-blue-200
                              focus:bg-white transition-all">
            </div>
        </div>

        {{-- Conversation list --}}
        <div id="conv-list" class="flex-1 overflow-y-auto chat-scroll py-2 space-y-0.5">
            @forelse($conversationsData as $data)
                <a href="{{ route('messages.show', $data['conversation']->id) }}"
                   id="conv-{{ $data['conversation']->id }}"
                   class="conv-link active-item-check flex items-center gap-3 mx-2 px-3 py-3
                          rounded-xl border border-transparent transition-all duration-150
                          {{ isset($activeConversation) && $activeConversation->id == $data['conversation']->id ? 'is-active' : '' }}">

                    @php
                        $otherUser = $data['conversation']->getOtherParticipant(auth()->user());
                        $otherUserId = $otherUser ? $otherUser->id : 0;
                    @endphp
                    {{-- Avatar: outer div = anchor, inner div clips the image --}}
                    <div class="relative avatar-sidebar-outer">
                        <div class="avatar-sidebar-inner ring-2 ring-white shadow-sm">
                            <img src="{{ $data['avatar_url'] }}"
                                 class="avatar-sidebar-img">
                        </div>
                        <template x-if="onlineUsers.includes({{ $otherUserId }})">
                            <span class="online-dot absolute -bottom-0.5 -right-0.5 w-3 h-3 bg-emerald-500
                                         rounded-full border-2 border-white z-10"></span>
                        </template>
                    </div>

                    {{-- Text --}}
                    <div class="flex-1 min-w-0">
                        <div class="flex items-baseline justify-between gap-1">
                            <span class="font-semibold text-slate-900 text-sm truncate">
                                {{ $data['display_name'] }}
                            </span>
                            <span class="text-[10px] text-slate-400 shrink-0">
                                {{ $data['last_message'] ? $data['last_message']->created_at->diffForHumans(null, true, true) : '' }}
                            </span>
                        </div>
                        <div class="flex items-center gap-1 mt-0.5">
                            <p id="last-msg-{{ $data['conversation']->id }}"
                               class="text-xs text-slate-500 truncate flex-1">
                                {{ $data['last_message'] ? $data['last_message']->message : 'Say hello! 👋' }}
                            </p>
                            @if($data['unread_count'] > 0)
                                <span class="shrink-0 min-w-[18px] h-[18px] px-1 bg-blue-600 rounded-full
                                             text-[10px] font-bold text-white flex items-center justify-center">
                                    {{ $data['unread_count'] }}
                                </span>
                            @endif
                        </div>
                    </div>
                </a>
            @empty
                <div class="flex flex-col items-center justify-center py-16 px-6 text-center">
                    <div class="w-14 h-14 bg-slate-100 rounded-2xl flex items-center justify-center mb-3">
                        <i class="bi bi-chat-heart text-slate-300 text-2xl"></i>
                    </div>
                    <p class="text-xs font-semibold text-slate-400 uppercase tracking-widest">No conversations</p>
                </div>
            @endforelse
        </div>
    </aside>

    {{-- ══════════════════════════════════════════
         RIGHT: CHAT AREA
         ══════════════════════════════════════════ --}}
    <main class="flex-1 flex flex-col min-w-0 {{ isset($activeConversation) ? '' : 'hidden lg:flex' }}">

        @if(isset($activeConversation))

            {{-- ── Chat header ── --}}
            <header class="flex items-center gap-3 px-4 py-3 border-b border-slate-200/60 bg-white shrink-0 z-10">
                {{-- Mobile back --}}
                <a href="{{ route('messages.index') }}"
                   class="lg:hidden -ml-1 w-9 h-9 rounded-xl hover:bg-slate-100 flex items-center
                          justify-center text-slate-500 transition-colors">
                    <i class="bi bi-chevron-left text-lg"></i>
                </a>

                @php
                    $headerOtherUser = $activeConversation->getOtherParticipant(auth()->user());
                    $headerOtherUserId = $headerOtherUser ? $headerOtherUser->id : 0;
                @endphp
                {{-- Contact avatar + status dot (rigid 40×40 wrapper) --}}
                <div class="relative avatar-header-outer">
                    <div class="avatar-header-inner ring-2 ring-slate-100 shadow-sm">
                        <img src="{{ $activeConversation->getAvatarUrl(auth()->user()) }}"
                             class="avatar-header-img">
                    </div>
                    @if($activeConversation->type === 'direct')
                        <span class="absolute -bottom-0.5 -right-0.5 w-3 h-3 rounded-full border-2 border-white z-10"
                              :class="onlineUsers.includes({{ $headerOtherUserId }}) ? 'bg-emerald-500 online-dot' : 'bg-slate-300'">
                        </span>
                    @endif
                </div>

                {{-- Name & online text --}}
                <div class="flex-1 min-w-0">
                    <h2 class="font-bold text-slate-900 text-sm truncate leading-tight">
                        {{ $activeConversation->getDisplayName(auth()->user()) }}
                        @if($activeConversation->type === 'event_group')
                            <span class="ml-1.5 text-[10px] font-bold text-blue-500 uppercase tracking-wider">Group</span>
                        @endif
                    </h2>
                    @if($activeConversation->type === 'direct')
                        <p class="text-[11px] mt-0.5 transition-colors"
                           :class="onlineUsers.includes({{ $headerOtherUserId }}) ? 'text-emerald-500' : 'text-slate-400'"
                           x-text="onlineUsers.includes({{ $headerOtherUserId }}) ? 'Active now' : 'Offline'">
                        </p>
                    @else
                        <p class="text-[11px] mt-0.5 text-slate-400">
                            Group Chat
                        </p>
                    @endif
                </div>

                {{-- Action buttons --}}
                <div class="flex gap-1 shrink-0 relative" x-data="{ showMoreMenu: false }">
                    <button title="Video" class="w-9 h-9 rounded-xl hover:bg-slate-100 text-slate-400
                                                  hover:text-blue-500 flex items-center justify-center transition-colors">
                        <i class="bi bi-camera-video text-base"></i>
                    </button>
                    <button title="Call"  class="w-9 h-9 rounded-xl hover:bg-slate-100 text-slate-400
                                                  hover:text-blue-500 flex items-center justify-center transition-colors">
                        <i class="bi bi-telephone text-base"></i>
                    </button>
                    <button type="button" title="More" 
                            @click="showMoreMenu = !showMoreMenu"
                            @click.away="showMoreMenu = false"
                            class="w-9 h-9 rounded-xl hover:bg-slate-100 text-slate-400 flex items-center justify-center transition-colors relative">
                        <i class="bi bi-three-dots-vertical text-base"></i>
                    </button>

                    {{-- More Dropdown Menu --}}
                    <div x-cloak x-show="showMoreMenu"
                         x-transition:enter="transition ease-out duration-100"
                         x-transition:enter-start="transform opacity-0 scale-95"
                         x-transition:enter-end="transform opacity-100 scale-100"
                         x-transition:leave="transition ease-in duration-75"
                         x-transition:leave-start="transform opacity-100 scale-100"
                         x-transition:leave-end="transform opacity-0 scale-95"
                         class="absolute right-0 top-11 w-48 bg-white border border-slate-200/80 rounded-xl shadow-lg py-1.5 z-50">
                         
                         {{-- Calendar Search Item --}}
                         <button type="button" @click="showMoreMenu = false; $nextTick(() => openDatePicker())"
                                 class="w-full text-left px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 flex items-center gap-2">
                             <i class="bi bi-calendar-event text-slate-400 text-sm"></i>
                             Search by Date
                         </button>
                         
                         <button type="button" class="w-full text-left px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 flex items-center gap-2">
                             <i class="bi bi-bell-slash text-slate-400 text-sm"></i>
                             Mute Notifications
                         </button>
                         
                         <button type="button" class="w-full text-left px-4 py-2 text-xs font-semibold text-red-600 hover:bg-red-50 flex items-center gap-2">
                             <i class="bi bi-trash text-red-400 text-sm"></i>
                             Delete Chat
                         </button>
                    </div>
                </div>
            </header>

            {{-- ── Messages body ── --}}
            <div id="msg-body" class="flex-1 overflow-y-auto chat-scroll px-4 py-5">

                {{-- Message loop --}}
                <template x-for="(msg, index) in messages" :key="msg.id ?? index">
                    <div>
                        {{-- Date separator: first message of each calendar day --}}
                        <div x-show="isFirstOfDay(index)" class="flex justify-center my-4">
                            <span class="date-sep-pill"
                                  :class="isDatePassed(msg) ? 'date-sep-passed' : ''">
                                <i class="bi bi-calendar3 text-slate-400" style="font-size:10px" :class="isDatePassed(msg) ? 'text-slate-400/70' : ''"></i>
                                <span x-text="getDateLabel(msg)"></span>
                            </span>
                        </div>

                        {{-- Outer wrapper: controls overall row direction & spacing --}}
                        <div x-show="!msg.deleted_at"
                             :id="'msg-container-' + (msg.id ?? index)"
                             class="flex w-full mb-1 transition-all duration-500 px-2 py-1"
                             :class="[
                                 isSystemMsg(msg) ? 'justify-center' : (isMine(msg) ? 'justify-end' : 'justify-start'),
                                 highlightedMessageId === msg.id ? 'msg-flash' : ''
                             ]">

                        {{-- ① SYSTEM message --}}
                        <template x-if="isSystemMsg(msg)">
                            <span class="text-[11px] text-slate-500 font-medium bg-white border
                                         border-slate-200 px-3 py-1 rounded-full shadow-sm my-2"
                                  x-text="msg.message">
                            </span>
                        </template>

                        {{-- ② INCOMING message (other user) --}}
                        <template x-if="!isSystemMsg(msg) && !isMine(msg)">
                            <div class="flex items-end gap-2 max-w-[72%]">

                                {{-- Avatar: visible only on last in group --}}
                                <div class="avatar-bubble-outer self-end"
                                     :style="isLastInGroup(index) ? '' : 'visibility:hidden'">
                                    <img :src="msg.sender && msg.sender.avatar_url
                                                 ? msg.sender.avatar_url
                                                 : '{{ asset('images/default-avatar.svg') }}'"
                                         class="avatar-bubble-img ring-2 ring-white shadow-sm">
                                </div>

                                {{-- Bubble + meta --}}
                                <div class="flex flex-col items-start gap-0.5">
                                    {{-- Sender name: first in group only --}}
                                    <span x-show="isFirstInGroup(index)"
                                          x-text="msg.sender ? msg.sender.name : ''"
                                          class="text-[11px] font-semibold text-slate-500 px-1">
                                    </span>

                                    {{-- Image attachment --}}
                                    <img x-show="msg.attachment_url && msg.attachment_type && msg.attachment_type.startsWith('image/')"
                                         :src="msg.attachment_url"
                                         class="max-h-56 rounded-2xl object-cover cursor-zoom-in shadow-sm border border-slate-200/60 mb-0.5"
                                         @click="msg.attachment_url && window.open(msg.attachment_url,'_blank')">

                                    {{-- File attachment --}}
                                    <a x-show="msg.attachment_url && (!msg.attachment_type || !msg.attachment_type.startsWith('image/'))"
                                       :href="msg.attachment_url" target="_blank"
                                       class="flex items-center gap-2.5 px-3 py-2 bg-white border border-slate-200
                                              rounded-2xl shadow-sm hover:border-blue-300 transition-colors mb-0.5">
                                        <div class="w-8 h-8 bg-blue-50 rounded-xl flex items-center justify-center shrink-0">
                                            <i class="bi bi-file-earmark-arrow-down text-blue-500"></i>
                                        </div>
                                        <div class="min-w-0">
                                            <p class="text-xs font-semibold text-slate-800">Attachment</p>
                                            <p class="text-[10px] text-slate-400">Tap to open</p>
                                        </div>
                                    </a>

                                    {{-- Location card (incoming) --}}
                                    <div x-show="hasLocation(msg)"
                                         class="w-64 max-w-full bg-white border border-slate-200 rounded-2xl p-3 shadow-sm mb-0.5">
                                        <div class="flex items-start gap-2.5">
                                            <div class="w-8 h-8 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                                                <i class="bi bi-geo-alt-fill text-sm"></i>
                                            </div>
                                            <div class="min-w-0 flex-1">
                                                <p class="text-xs font-bold text-slate-800 truncate"
                                                   x-text="msg.location_label || 'Shared location'"></p>
                                                <p class="text-[11px] text-slate-500 mt-0.5"
                                                   x-text="Number(msg.latitude).toFixed(4) + ', ' + Number(msg.longitude).toFixed(4)"></p>
                                                <p x-show="msg.location_accuracy !== null && msg.location_accuracy !== undefined"
                                                   class="text-[10px] text-slate-400 mt-0.5"
                                                   x-text="formatAccuracy(msg.location_accuracy)"></p>
                                            </div>
                                        </div>
                                        <a :href="mapUrl(msg)"
                                           target="_blank"
                                           rel="noopener noreferrer"
                                           class="mt-2.5 w-full inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-700 text-xs font-semibold transition-colors">
                                            <i class="bi bi-box-arrow-up-right text-[11px]"></i>
                                            <span>Open in Maps</span>
                                        </a>
                                    </div>

                                    {{-- Text bubble --}}
                                    <div x-show="msg.message && msg.message.trim() !== '' && !(hasLocation(msg) && msg.message === '📍 Shared location')"
                                         class="bbl-in px-3.5 py-2 text-[13.5px] leading-snug break-words
                                                bg-white border border-slate-200 text-slate-800 shadow-sm">
                                        <span x-text="msg.message" class="whitespace-pre-wrap"></span>
                                    </div>

                                    {{-- Timestamp: last in group only --}}
                                    <span x-show="isLastInGroup(index)"
                                          x-text="msg.formatted_time || 'Just now'"
                                          class="text-[10px] text-slate-400 px-1 mt-0.5">
                                    </span>
                                </div>
                            </div>
                        </template>

                        {{-- ③ OUTGOING message (mine) --}}
                        <template x-if="!isSystemMsg(msg) && isMine(msg)">
                            <div class="group flex items-end gap-1.5 max-w-[80%] sm:max-w-[72%]">
                                <button type="button"
                                        @click="deleteMessage(msg)"
                                        title="Delete message"
                                        class="opacity-0 group-hover:opacity-100 focus:opacity-100 w-7 h-7 rounded-full hover:bg-red-50 text-slate-300 hover:text-red-500 flex items-center justify-center transition-all shrink-0 mb-1">
                                    <i class="bi bi-trash text-xs"></i>
                                </button>
                                <div class="flex flex-col items-end gap-0.5 min-w-0">

                                {{-- Image attachment --}}
                                <img x-show="msg.attachment_url && msg.attachment_type && msg.attachment_type.startsWith('image/')"
                                     :src="msg.attachment_url"
                                     class="max-h-56 rounded-2xl object-cover cursor-zoom-in shadow-sm border border-slate-200/60 mb-0.5"
                                     @click="msg.attachment_url && window.open(msg.attachment_url,'_blank')">

                                {{-- File attachment --}}
                                <a x-show="msg.attachment_url && (!msg.attachment_type || !msg.attachment_type.startsWith('image/'))"
                                   :href="msg.attachment_url" target="_blank"
                                   class="flex items-center gap-2.5 px-3 py-2 bg-white border border-slate-200
                                          rounded-2xl shadow-sm hover:border-blue-300 transition-colors mb-0.5">
                                    <div class="w-8 h-8 bg-blue-50 rounded-xl flex items-center justify-center shrink-0">
                                        <i class="bi bi-file-earmark-arrow-down text-blue-500"></i>
                                    </div>
                                    <div class="min-w-0">
                                        <p class="text-xs font-semibold text-slate-800">Attachment</p>
                                        <p class="text-[10px] text-slate-400">Tap to open</p>
                                    </div>
                                </a>

                                {{-- Location card (outgoing) --}}
                                <div x-show="hasLocation(msg)"
                                     class="w-64 max-w-full bg-blue-600 text-white rounded-2xl p-3 shadow-sm mb-0.5">
                                    <div class="flex items-start gap-2.5">
                                        <div class="w-8 h-8 rounded-xl bg-white/15 text-white flex items-center justify-center shrink-0">
                                            <i class="bi bi-geo-alt-fill text-sm"></i>
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <p class="text-xs font-bold text-white truncate"
                                               x-text="msg.location_label || 'Shared location'"></p>
                                            <p class="text-[11px] text-blue-100 mt-0.5"
                                               x-text="Number(msg.latitude).toFixed(4) + ', ' + Number(msg.longitude).toFixed(4)"></p>
                                            <p x-show="msg.location_accuracy !== null && msg.location_accuracy !== undefined"
                                               class="text-[10px] text-blue-100/90 mt-0.5"
                                               x-text="formatAccuracy(msg.location_accuracy)"></p>
                                        </div>
                                    </div>
                                    <a :href="mapUrl(msg)"
                                       target="_blank"
                                       rel="noopener noreferrer"
                                       class="mt-2.5 w-full inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-xl bg-white/15 hover:bg-white/25 text-white text-xs font-semibold transition-colors">
                                        <i class="bi bi-box-arrow-up-right text-[11px]"></i>
                                        <span>Open in Maps</span>
                                    </a>
                                </div>

                                {{-- Text bubble --}}
                                <div x-show="msg.message && msg.message.trim() !== '' && !(hasLocation(msg) && msg.message === '📍 Shared location')"
                                     class="bbl-out px-3.5 py-2 text-[13.5px] leading-snug break-words
                                            bg-blue-600 text-white shadow-sm">
                                    <span x-text="msg.message" class="whitespace-pre-wrap"></span>
                                </div>

                                {{-- Timestamp + read tick: last in group only --}}
                                <div x-show="isLastInGroup(index)" class="flex items-center gap-1 px-1 mt-0.5">
                                    <i class="bi bi-check2-all text-[11px] text-blue-400"></i>
                                    <span x-text="msg.formatted_time || 'Just now'"
                                          class="text-[10px] text-slate-400"></span>
                                </div>
                                </div>
                            </div>
                        </template>
                        </div>{{-- close message row flex div --}}
                    </div>{{-- close outer message+separator wrapper --}}
                </template>

                {{-- Scroll anchor --}}
                <div id="msg-end"></div>
            </div>

            {{-- ── Input area ── --}}
            <div class="bg-white border-t border-slate-200/60 px-4 py-3 shrink-0">

                {{-- Attachment preview bar --}}
                <div x-cloak x-show="attachmentPreview"
                     class="flex items-center gap-3 mb-3 p-3 bg-slate-50 border border-slate-200 rounded-xl">
                    <img x-show="attachmentIsImage"
                         :src="attachmentPreview"
                         class="w-12 h-12 object-cover rounded-lg shadow-sm shrink-0">
                    <div x-show="!attachmentIsImage"
                         class="w-12 h-12 bg-blue-50 rounded-lg flex items-center justify-center shrink-0">
                        <i class="bi bi-file-earmark-text text-blue-500 text-xl"></i>
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-xs font-semibold text-slate-800 truncate" x-text="attachmentName"></p>
                        <p class="text-[10px] text-slate-400" x-text="attachmentSizeLabel"></p>
                    </div>
                    <button @click="clearAttachment()"
                            class="w-7 h-7 rounded-full bg-red-50 hover:bg-red-100 text-red-500
                                   flex items-center justify-center transition-colors shrink-0">
                        <i class="bi bi-x text-sm font-bold"></i>
                    </button>
                </div>

                {{-- Location error banner --}}
                <div x-cloak x-show="locationError"
                     class="flex items-start gap-2.5 mb-3 p-3 bg-red-50 border border-red-200 rounded-xl text-red-700">
                    <i class="bi bi-exclamation-triangle-fill text-sm mt-0.5 shrink-0"></i>
                    <div class="flex-1 min-w-0">
                        <p class="text-xs font-medium" x-text="locationError"></p>
                        <div x-show="offerManualFallback || offerApproximateFallback || locationHelpKind" class="flex flex-wrap items-center gap-2 mt-1.5">
                            <button x-show="offerApproximateFallback"
                                    type="button"
                                    @click="useApproximateLocation()"
                                    :disabled="loadingApproximateLocation"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white border border-red-200 hover:bg-red-100/60 text-red-700 text-[11px] font-semibold transition-colors disabled:opacity-60">
                                <i x-show="!loadingApproximateLocation" class="bi bi-broadcast text-[11px]"></i>
                                <span x-show="loadingApproximateLocation"
                                      class="spin-icon w-3 h-3 border-2 border-red-200 border-t-red-600 rounded-full inline-block"></span>
                                <span x-text="loadingApproximateLocation ? 'Locating…' : 'Use approximate location'"></span>
                            </button>
                            <button x-show="offerManualFallback"
                                    type="button"
                                    @click="openManualLocation()"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white border border-red-200 hover:bg-red-100/60 text-red-700 text-[11px] font-semibold transition-colors">
                                <i class="bi bi-pencil-square text-[11px]"></i>
                                Enter location manually
                            </button>
                            <button x-show="locationHelpKind === 'full'"
                                    type="button"
                                    @click="openLocationHelp('full')"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white border border-red-200 hover:bg-red-100/60 text-red-700 text-[11px] font-semibold transition-colors">
                                <i class="bi bi-question-circle text-[11px]"></i>
                                How to fix this
                            </button>
                            <button x-show="locationHelpKind === 'permission'"
                                    type="button"
                                    @click="openLocationHelp('permission')"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white border border-red-200 hover:bg-red-100/60 text-red-700 text-[11px] font-semibold transition-colors">
                                <i class="bi bi-shield-lock text-[11px]"></i>
                                How to allow location
                            </button>
                        </div>
                        <p x-show="offerApproximateFallback" class="mt-1.5 text-[10px] text-red-600/90">
                            Privacy note: Approximate location sends your IP address to ip-api.com and may be inaccurate on a VPN.
                        </p>
                    </div>
                    <button type="button" @click="locationError = null; offerManualFallback = false; offerApproximateFallback = false; locationHelpKind = null"
                            class="w-6 h-6 rounded-full hover:bg-red-100 text-red-500 flex items-center justify-center shrink-0">
                        <i class="bi bi-x text-sm font-bold"></i>
                    </button>
                </div>

                {{-- Manual location entry form --}}
                <div x-cloak x-show="showManualLocation"
                     class="mb-3 p-3 bg-slate-50 border border-slate-200 rounded-xl">
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <p class="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                            <i class="bi bi-geo-alt text-emerald-600"></i>
                            Enter location manually
                        </p>
                        <button type="button" @click="cancelManualLocation()"
                                class="w-6 h-6 rounded-full hover:bg-slate-200 text-slate-500 flex items-center justify-center shrink-0">
                            <i class="bi bi-x text-sm font-bold"></i>
                        </button>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                        <div>
                            <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">Latitude (-90 to 90)</label>
                            <input type="number" step="any" x-model="manualLat"
                                   @keydown.enter.prevent="submitManualLocation()"
                                   placeholder="e.g. 7.1000"
                                   class="w-full px-2.5 py-1.5 text-xs bg-white border border-slate-200 rounded-lg focus:outline-none focus:border-emerald-400">
                        </div>
                        <div>
                            <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">Longitude (-180 to 180)</label>
                            <input type="number" step="any" x-model="manualLng"
                                   @keydown.enter.prevent="submitManualLocation()"
                                   placeholder="e.g. 125.6000"
                                   class="w-full px-2.5 py-1.5 text-xs bg-white border border-slate-200 rounded-lg focus:outline-none focus:border-emerald-400">
                        </div>
                        <div>
                            <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">Label (optional)</label>
                            <input type="text" maxlength="150" x-model="manualLabel"
                                   @keydown.enter.prevent="submitManualLocation()"
                                   placeholder="Pinned location"
                                   class="w-full px-2.5 py-1.5 text-xs bg-white border border-slate-200 rounded-lg focus:outline-none focus:border-emerald-400">
                        </div>
                    </div>
                    <p x-cloak x-show="manualLocationError" x-text="manualLocationError"
                       class="text-[11px] font-medium text-red-600 mt-1.5"></p>
                    <div class="flex items-center justify-end gap-2 mt-2.5">
                        <button type="button" @click="cancelManualLocation()"
                                class="px-2.5 py-1 rounded-lg text-xs font-medium text-slate-600 hover:bg-slate-200/70 transition-colors">
                            Cancel
                        </button>
                        <button type="button" @click="submitManualLocation()"
                                class="px-3 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold transition-colors">
                            Use coordinates
                        </button>
                    </div>
                </div>

                {{-- Location confirmation card before sending --}}
                <div x-cloak x-show="pendingLocation"
                     class="flex items-center gap-3 mb-3 p-3 bg-emerald-50/70 border border-emerald-200 rounded-xl">
                    <div class="w-10 h-10 bg-emerald-100 text-emerald-600 rounded-lg flex items-center justify-center shrink-0">
                        <i class="bi bi-geo-alt-fill text-lg"></i>
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-xs font-bold text-slate-800 truncate"
                           x-text="pendingLocation ? pendingLocation.location_label : ''"></p>
                        <p class="text-[11px] text-slate-600"
                           x-text="pendingLocation && pendingLocation.source === 'current'
                               ? 'Share my current location with this conversation'
                               : (pendingLocation && pendingLocation.source === 'approximate'
                                   ? 'Approximate location (based on network)'
                                   : (pendingLocation && pendingLocation.source === 'manual'
                                       ? 'Manual pinned location'
                                       : 'Event venue location'))"></p>
                        <p class="text-[10px] text-slate-500 mt-0.5"
                           x-text="pendingLocation
                               ? (Number(pendingLocation.latitude).toFixed(4) + ', ' + Number(pendingLocation.longitude).toFixed(4)
                                   + (pendingLocation.location_accuracy !== null && pendingLocation.location_accuracy !== undefined
                                       ? ' · ' + formatAccuracy(pendingLocation.location_accuracy)
                                       : ''))
                               : ''"></p>
                    </div>
                    <button type="button" @click="sendMessage()" :disabled="sending"
                            class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold transition-colors shrink-0 disabled:opacity-50">
                        Send pin
                    </button>
                    <button type="button" @click="clearLocation()"
                            class="w-7 h-7 rounded-full bg-red-50 hover:bg-red-100 text-red-500
                                   flex items-center justify-center transition-colors shrink-0">
                        <i class="bi bi-x text-sm font-bold"></i>
                    </button>
                </div>

                {{-- Compose row --}}
                <form @submit.prevent="sendMessage()" class="flex items-end gap-2 relative">

                    {{-- Hidden file input --}}
                    <input type="file" x-ref="fileInput" @change="handleFile($event)" class="hidden">

                    {{-- Attach button --}}
                    <button type="button" @click="$refs.fileInput.click()" title="Attach file"
                            class="shrink-0 w-10 h-10 rounded-xl bg-slate-100 hover:bg-blue-50
                                   text-slate-500 hover:text-blue-600 flex items-center justify-center
                                   transition-colors">
                        <i class="bi bi-paperclip text-lg"></i>
                    </button>

                    {{-- Location picker button + popover --}}
                    <div class="relative shrink-0" @click.away="showLocationMenu = false">
                        <button type="button"
                                @click="showLocationMenu = !showLocationMenu"
                                title="Share location"
                                :disabled="locatingLocation || sending"
                                class="w-10 h-10 rounded-xl bg-slate-100 hover:bg-emerald-50
                                       text-slate-500 hover:text-emerald-600 flex items-center justify-center
                                       transition-colors disabled:opacity-60">
                            <i x-show="!locatingLocation" class="bi bi-geo-alt text-lg"></i>
                            <span x-show="locatingLocation"
                                  class="spin-icon w-4 h-4 border-2 border-emerald-200 border-t-emerald-600 rounded-full inline-block">
                            </span>
                        </button>

                        <div x-cloak x-show="showLocationMenu"
                             x-transition:enter="transition ease-out duration-100"
                             x-transition:enter-start="transform opacity-0 scale-95"
                             x-transition:enter-end="transform opacity-100 scale-100"
                             x-transition:leave="transition ease-in duration-75"
                             x-transition:leave-start="transform opacity-100 scale-100"
                             x-transition:leave-end="transform opacity-0 scale-95"
                             class="absolute bottom-12 left-0 w-64 max-w-[calc(100vw-2rem)] bg-white border border-slate-200 rounded-2xl shadow-xl p-1.5 z-40">
                            <button type="button"
                                    @click="requestCurrentLocation()"
                                    class="w-full text-left px-3 py-2.5 rounded-xl hover:bg-emerald-50 transition-colors flex items-start gap-2.5">
                                <i class="bi bi-crosshair text-emerald-600 text-sm mt-0.5 shrink-0"></i>
                                <div class="min-w-0">
                                    <p class="text-xs font-semibold text-slate-800">Share my location</p>
                                    <p class="text-[10px] text-slate-500 leading-snug">Share my current location with this conversation</p>
                                </div>
                            </button>

                            <button x-show="eventLocation"
                                    type="button"
                                    @click="selectEventLocation()"
                                    class="w-full text-left px-3 py-2.5 rounded-xl hover:bg-blue-50 transition-colors flex items-start gap-2.5 mt-0.5">
                                <i class="bi bi-pin-map-fill text-blue-600 text-sm mt-0.5 shrink-0"></i>
                                <div class="min-w-0">
                                    <p class="text-xs font-semibold text-slate-800">Share event location</p>
                                    <p class="text-[10px] text-slate-500 truncate" x-text="eventLocation ? eventLocation.label : ''"></p>
                                </div>
                            </button>

                            <button type="button"
                                    @click="openManualLocation()"
                                    class="w-full text-left px-3 py-2.5 rounded-xl hover:bg-slate-50 transition-colors flex items-start gap-2.5 mt-0.5">
                                <i class="bi bi-pencil-square text-slate-600 text-sm mt-0.5 shrink-0"></i>
                                <div class="min-w-0">
                                    <p class="text-xs font-semibold text-slate-800">Enter location manually</p>
                                    <p class="text-[10px] text-slate-500 leading-snug">Type latitude and longitude coordinates</p>
                                </div>
                            </button>
                        </div>
                    </div>

                    {{-- Text input wrapper --}}
                    <div class="flex-1 flex items-end bg-slate-100 rounded-2xl border border-transparent
                                focus-within:bg-white focus-within:border-blue-300 focus-within:ring-2
                                focus-within:ring-blue-100 transition-all">
                        <textarea x-ref="ta"
                                  x-model="draft"
                                  @keydown.enter.prevent="$event.shiftKey ? null : sendMessage()"
                                  @input="growTA()"
                                  placeholder="Type a message…"
                                  rows="1"
                                  :disabled="sending"
                                  class="flex-1 bg-transparent border-none outline-none ring-0
                                         py-2.5 pl-4 pr-2 text-[13.5px] text-slate-800 placeholder-slate-400
                                         resize-none chat-scroll"
                                  style="max-height:112px; overflow-y:hidden">
                        </textarea>
                        <button type="button" title="Emoji"
                                class="w-9 h-9 rounded-xl text-slate-400 hover:text-amber-500 shrink-0
                                       flex items-center justify-center transition-colors mb-0.5 mr-0.5">
                            <i class="bi bi-emoji-smile text-lg"></i>
                        </button>
                    </div>

                    {{-- Send button --}}
                    <button type="submit"
                            class="shrink-0 w-10 h-10 rounded-2xl flex items-center justify-center
                                   transition-all active:scale-90"
                            :class="canSend()
                                      ? 'bg-blue-600 hover:bg-blue-700 text-white shadow-lg shadow-blue-200'
                                      : 'bg-slate-100 text-slate-400 cursor-not-allowed'"
                            :disabled="!canSend() || sending">
                        <i x-show="!sending" class="bi bi-send-fill text-sm"></i>
                        <span x-show="sending"
                              class="spin-icon w-4 h-4 border-2 border-white/30 border-t-white rounded-full inline-block">
                        </span>
                    </button>
                </form>
            </div>

        @else

            {{-- ── Empty state ── --}}
            <div class="flex-1 flex flex-col items-center justify-center bg-slate-50/40 p-10 text-center">
                <div class="w-20 h-20 bg-emerald-50 border border-emerald-100 rounded-3xl shadow-sm
                             flex items-center justify-center mb-5">
                    <i class="bi bi-chat-dots text-4xl text-emerald-500"></i>
                </div>
                <h2 class="text-xl font-extrabold text-emerald-600 tracking-tight mb-2">Your Messages</h2>
                <p class="text-sm text-slate-500 max-w-xs leading-relaxed">
                    Pick a conversation from the list to start chatting with organizers and volunteers.
                </p>
                
            </div>

        @endif
    </main>

    {{-- ── Date Picker Modal ── --}}
    <div x-cloak x-show="showDatePickerModal"
         class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-[100] flex items-center justify-center p-4 transition-all duration-300"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0">
         
         <div class="w-full max-w-sm bg-white rounded-3xl shadow-2xl border border-slate-200/80 overflow-hidden transform transition-all"
              @click.away="showDatePickerModal = false"
              x-transition:enter="transition ease-out duration-300"
              x-transition:enter-start="opacity-0 scale-95 translate-y-4"
              x-transition:enter-end="opacity-100 scale-100 translate-y-0"
              x-transition:leave="transition ease-in duration-200"
              x-transition:leave-start="opacity-100 scale-100 translate-y-0"
              x-transition:leave-end="opacity-0 scale-95 translate-y-4">
              
              {{-- Header --}}
              <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100 bg-slate-50/50">
                  <h3 class="text-sm font-extrabold text-slate-800 tracking-tight flex items-center gap-2">
                      <i class="bi bi-calendar3 text-blue-500"></i>
                      Jump to Date
                  </h3>
                  <button type="button" @click="showDatePickerModal = false" 
                          class="w-7 h-7 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 flex items-center justify-center transition-colors">
                      <i class="bi bi-x text-lg font-bold"></i>
                  </button>
              </div>
              
              {{-- Calendar Navigation --}}
              <div class="px-6 py-4 flex items-center justify-between">
                  <button type="button" @click="prevMonth()" 
                          class="w-8 h-8 rounded-xl bg-slate-50 hover:bg-slate-100 border border-slate-200 text-slate-600 flex items-center justify-center transition-colors">
                      <i class="bi bi-chevron-left text-sm"></i>
                  </button>
                  <span class="text-sm font-bold text-slate-800" x-text="getPickerMonthName() + ' ' + pickerYear"></span>
                  <button type="button" @click="nextMonth()" 
                          class="w-8 h-8 rounded-xl bg-slate-50 hover:bg-slate-100 border border-slate-200 text-slate-600 flex items-center justify-center transition-colors">
                      <i class="bi bi-chevron-right text-sm"></i>
                  </button>
              </div>
              
              {{-- Days of Week Headers --}}
              <div class="grid grid-cols-7 gap-1 px-6 text-center text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">
                  <div>Su</div>
                  <div>Mo</div>
                  <div>Tu</div>
                  <div>We</div>
                  <div>Th</div>
                  <div>Fr</div>
                  <div>Sa</div>
              </div>
              
              {{-- Days Grid --}}
              <div class="grid grid-cols-7 gap-1 px-6 pb-6 text-center">
                  <template x-for="dayObj in pickerDays">
                      <div class="aspect-square">
                          <template x-if="dayObj.day === null">
                              <div class="w-full h-full"></div>
                          </template>
                          
                          <template x-if="dayObj.day !== null">
                              <button type="button" @click="scrollToDate(dayObj.dateString); showDatePickerModal = false"
                                      :class="[
                                          'w-full h-full rounded-xl text-xs font-semibold transition-all relative flex flex-col items-center justify-center',
                                          dayObj.isToday 
                                              ? 'bg-blue-50 text-blue-600 border border-blue-200 font-bold' 
                                              : (dayObj.isPassed 
                                                  ? 'text-slate-400/60 bg-slate-50/40 hover:bg-slate-100/50' 
                                                  : 'text-slate-700 hover:bg-slate-100 hover:text-slate-900'),
                                          dayObj.hasMessages
                                              ? 'font-bold text-blue-600 ring-1 ring-blue-100'
                                              : ''
                                      ]">
                                  <span x-text="dayObj.day"></span>
                                  {{-- Tiny dot indicator if day has messages --}}
                                  <template x-if="dayObj.hasMessages">
                                      <span class="absolute bottom-1.5 w-1 h-1 bg-blue-600 rounded-full"></span>
                                  </template>
                              </button>
                          </template>
                      </div>
                  </template>
              </div>
              
              {{-- Quick Selection / Legend --}}
              <div class="px-6 py-3.5 bg-slate-50 border-t border-slate-100 text-[11px] text-slate-500 flex justify-between items-center">
                  <div class="flex items-center gap-1.5">
                      <span class="w-1.5 h-1.5 bg-blue-600 rounded-full"></span>
                      <span>Has messages</span>
                  </div>
                  <button type="button" @click="scrollToDate(new Date().toISOString().split('T')[0]); showDatePickerModal = false"
                          class="text-blue-600 hover:text-blue-700 font-bold transition-colors">
                      Today
                  </button>
              </div>
         </div>
    </div>

    {{-- ── Location Troubleshooting Help Modal ── --}}
    <div x-cloak x-show="showLocationHelpModal"
         @keydown.escape.window="if (showLocationHelpModal) closeLocationHelp()"
         @click.self="closeLocationHelp()"
         class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-[110] flex items-center justify-center p-4"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0">

        <div x-ref="locationHelpDialog"
             role="dialog"
             aria-modal="true"
             aria-labelledby="location-help-modal-title"
             tabindex="-1"
             @keydown.tab="trapLocationHelpFocus($event)"
             class="w-full max-w-2xl max-h-[90vh] bg-white rounded-3xl shadow-2xl border border-slate-200/80 overflow-hidden flex flex-col focus:outline-none"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 scale-95 translate-y-2"
             x-transition:enter-end="opacity-100 scale-100 translate-y-0"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 scale-100 translate-y-0"
             x-transition:leave-end="opacity-0 scale-95 translate-y-2">

            {{-- Header --}}
            <div class="flex items-center justify-between gap-3 px-6 py-4 border-b border-slate-100 bg-slate-50/70 shrink-0">
                <div class="flex items-center gap-2.5 min-w-0">
                    <span class="w-8 h-8 rounded-xl bg-emerald-100 text-emerald-600 flex items-center justify-center shrink-0">
                        <i class="bi bi-geo-alt-fill text-sm"></i>
                    </span>
                    <h3 id="location-help-modal-title" class="text-sm sm:text-base font-extrabold text-slate-900 tracking-tight truncate">
                        <span x-show="locationHelpMode !== 'permission'">{{ config('location_help.title') }}</span>
                        <span x-show="locationHelpMode === 'permission'">{{ config('location_help.permission_title') }}</span>
                    </h3>
                </div>
                <button type="button"
                        @click="closeLocationHelp()"
                        aria-label="Close location help modal"
                        class="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-600 flex items-center justify-center transition-colors shrink-0 focus:outline-none focus:ring-2 focus:ring-emerald-500">
                    <i class="bi bi-x text-lg font-bold"></i>
                </button>
            </div>

            {{-- Body --}}
            <div class="px-6 py-5 overflow-y-auto chat-scroll space-y-4">
                {{-- Permission-denied browser-only view (err.code === 1) --}}
                <div x-show="locationHelpMode === 'permission'" class="space-y-3">
                    @include('help.partials.location-steps', ['mode' => 'permission'])

                    <div class="pt-1">
                        <button type="button"
                                @click="locationHelpMode = 'full'"
                                class="text-xs font-semibold text-emerald-700 hover:text-emerald-800 underline underline-offset-2 focus:outline-none focus:ring-2 focus:ring-emerald-500 rounded">
                            Still blocked or timing out? View OS-specific troubleshooting steps
                        </button>
                    </div>
                </div>

                {{-- Full OS-specific troubleshooting view (err.code === 2 or 3) --}}
                <div x-show="locationHelpMode !== 'permission'" class="space-y-4">
                    <div role="tablist" aria-label="Operating system" class="flex flex-wrap items-center gap-2">
                        @foreach (config('location_help.oses') as $osKey => $osData)
                            <button type="button"
                                    role="tab"
                                    id="loc-tab-{{ $osKey }}"
                                    aria-controls="loc-panel-{{ $osKey }}"
                                    :aria-selected="locationHelpOs === '{{ $osKey }}' ? 'true' : 'false'"
                                    :tabindex="locationHelpOs === '{{ $osKey }}' ? 0 : -1"
                                    @click="locationHelpOs = '{{ $osKey }}'"
                                    @keydown.arrow-right.prevent="cycleLocationHelpOs(1)"
                                    @keydown.arrow-left.prevent="cycleLocationHelpOs(-1)"
                                    @keydown.home.prevent="focusLocationHelpOs('windows')"
                                    @keydown.end.prevent="focusLocationHelpOs('ios')"
                                    :class="locationHelpOs === '{{ $osKey }}'
                                        ? 'bg-emerald-600 text-white border-emerald-600 shadow-sm'
                                        : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border text-xs font-semibold transition-colors focus:outline-none focus:ring-2 focus:ring-emerald-500">
                                <i class="bi {{ $osData['icon'] }}"></i>
                                <span>{{ $osData['label'] }}</span>
                            </button>
                        @endforeach
                    </div>

                    @foreach (config('location_help.oses') as $osKey => $osData)
                        <div role="tabpanel"
                             id="loc-panel-{{ $osKey }}"
                             aria-labelledby="loc-tab-{{ $osKey }}"
                             tabindex="0"
                             x-show="locationHelpOs === '{{ $osKey }}'"
                             class="focus:outline-none">
                            @include('help.partials.location-steps', [
                                'mode' => 'os',
                                'osKey' => $osKey,
                                'osData' => $osData,
                            ])
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Footer --}}
            <div class="px-6 py-4 bg-slate-50 border-t border-slate-200/80 space-y-3 shrink-0">
                <p class="text-xs font-medium text-slate-700">
                    {{ config('location_help.footer_note') }}
                </p>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button"
                                @click="closeLocationHelp(); openManualLocation();"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold transition-colors focus:outline-none focus:ring-2 focus:ring-emerald-500">
                            <i class="bi bi-pencil-square"></i>
                            Enter location manually
                        </button>
                        <button type="button"
                                @click="copyLocationDiagnostics()"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 text-xs font-semibold transition-colors focus:outline-none focus:ring-2 focus:ring-emerald-500">
                            <i class="bi" :class="diagnosticsCopyStatus === 'copied' ? 'bi-check2 text-emerald-600' : 'bi-clipboard'"></i>
                            <span x-text="diagnosticsCopyStatus === 'copied' ? 'Copied!' : (diagnosticsCopyStatus === 'failed' ? 'Copy failed' : 'Copy troubleshooting info')"></span>
                        </button>
                    </div>
                    <a href="{{ route('help.share-location') }}"
                       target="_blank"
                       rel="noopener noreferrer"
                       class="inline-flex items-center gap-1 text-xs font-semibold text-emerald-700 hover:text-emerald-800 underline underline-offset-2 focus:outline-none focus:ring-2 focus:ring-emerald-500 rounded">
                        Open full guide
                        <i class="bi bi-box-arrow-up-right text-[11px]"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function chatApp() {
    return {
        /* ── State ─────────────────────────────────── */
        messages:        [],
        draft:           '',
        sending:         false,
        connectionStatus: 'connecting',
        onlineUsers:     window.onlineUsers || [],

        /* Attachment state */
        attachmentFile:    null,
        attachmentPreview: null,
        attachmentIsImage: false,
        attachmentName:    '',
        attachmentSizeLabel: '',

        /* Location state */
        showLocationMenu:           false,
        locatingLocation:           false,
        locationError:              null,
        offerManualFallback:        false,
        offerApproximateFallback:   false,
        loadingApproximateLocation: false,
        locationHelpKind:           null,
        showLocationHelpModal:      false,
        locationHelpMode:           'full',
        locationHelpOs:             'windows',
        lastLocationErrorCode:      null,
        lastLocationErrorMessage:   null,
        diagnosticsCopyStatus:      null,
        _locationHelpPrevFocus:     null,
        _diagnosticsCopyTimer:      null,
        showManualLocation:         false,
        manualLat:                  '',
        manualLng:                  '',
        manualLabel:                'Pinned location',
        manualLocationError:        null,
        pendingLocation:            null,
        eventLocation:              null,

        /* Datepicker state */
        showDatePickerModal: false,
        pickerYear: new Date().getFullYear(),
        pickerMonth: new Date().getMonth(),
        pickerDays: [],
        highlightedMessageId: null,

        /* Internal */
        conversationId:           null,
        authId:                   null,
        csrfToken:                null,
        sendRoute:                null,
        allMessagesRoute:         null,
        deleteRoute:              null,
        approximateLocationRoute: null,
        seenIds:                  new Set(),

        /* ── Helpers ───────────────────────────────── */
        isMine(msg)      { return parseInt(msg.user_id) === parseInt(this.authId); },
        isSystemMsg(msg) { return msg.user_id === null || msg.user_id === undefined || !!msg.is_system_message; },
        hasLocation(msg) {
            return !!msg && !msg.deleted_at
                && msg.latitude !== null && msg.latitude !== undefined
                && msg.longitude !== null && msg.longitude !== undefined;
        },
        mapUrl(msg) {
            return msg.map_url || (`https://www.google.com/maps?q=${msg.latitude},${msg.longitude}`);
        },
        formatAccuracy(acc) {
            if (acc === null || acc === undefined || acc === '') return '';
            return `± ${Math.round(Number(acc))} m`;
        },
        canSend() {
            return !this.sending && (
                this.draft.trim() !== '' ||
                this.attachmentFile !== null ||
                this.pendingLocation !== null
            );
        },

        isLastInGroup(index) {
            if (index >= this.messages.length - 1) return true;
            const a = this.messages[index];
            const b = this.messages[index + 1];
            if (this.isSystemMsg(a) || this.isSystemMsg(b)) return true;
            return a.user_id !== b.user_id;
        },
        isFirstInGroup(index) {
            if (index === 0) return true;
            const a = this.messages[index];
            const b = this.messages[index - 1];
            if (this.isSystemMsg(a) || this.isSystemMsg(b)) return true;
            return a.user_id !== b.user_id;
        },

        /* ── Date helpers (Telegram-style separators) ── */
        _msgDay(msg) {
            if (!msg.created_at) return null;
            const d = new Date(msg.created_at);
            return `${d.getFullYear()}-${d.getMonth()}-${d.getDate()}`;
        },
        isFirstOfDay(index) {
            if (index === 0) return true;
            return this._msgDay(this.messages[index]) !== this._msgDay(this.messages[index - 1]);
        },
        getDateLabel(msg) {
            if (!msg.created_at) return '';
            const d   = new Date(msg.created_at);
            const now = new Date();
            const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
            const msgDate = new Date(d.getFullYear(), d.getMonth(), d.getDate());
            const diffDays = Math.round((today - msgDate) / 86400000);
            if (diffDays === 0) return 'Today';
            if (diffDays === 1) return 'Yesterday';
            const opts = diffDays < 365
                ? { month: 'long', day: 'numeric' }
                : { month: 'long', day: 'numeric', year: 'numeric' };
            return d.toLocaleDateString(undefined, opts);
        },
        isDatePassed(msg) {
            if (!msg.created_at) return false;
            const d = new Date(msg.created_at);
            const now = new Date();
            const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
            const msgDate = new Date(d.getFullYear(), d.getMonth(), d.getDate());
            return msgDate.getTime() < today.getTime();
        },

        /* ── Datepicker & Search by Date helpers ── */
        openDatePicker() {
            this.pickerYear = new Date().getFullYear();
            this.pickerMonth = new Date().getMonth();
            this.generatePickerDays();
            this.showDatePickerModal = true;
        },

        generatePickerDays() {
            const year = this.pickerYear;
            const month = this.pickerMonth;
            const daysInMonth = new Date(year, month + 1, 0).getDate();
            const firstDay = new Date(year, month, 1).getDay();
            
            const arr = [];
            for (let i = 0; i < firstDay; i++) {
                arr.push({ day: null, hasMessages: false, isToday: false, dateString: '' });
            }
            
            const now = new Date();
            const todayY = now.getFullYear();
            const todayM = now.getMonth();
            const todayD = now.getDate();
            const today = new Date(todayY, todayM, todayD);
            
            for (let d = 1; d <= daysInMonth; d++) {
                const isToday = (year === todayY && month === todayM && d === todayD);
                const cellDate = new Date(year, month, d);
                const isPassed = cellDate.getTime() < today.getTime();
                const hasMessages = this.hasMessagesOnDate(year, month, d);
                const dateString = `${year}-${String(month + 1).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
                
                arr.push({
                    day: d,
                    hasMessages,
                    isToday,
                    isPassed,
                    dateString
                });
            }
            this.pickerDays = arr;
        },

        hasMessagesOnDate(year, month, day) {
            return this.messages.some(m => {
                if (!m.created_at) return false;
                const d = new Date(m.created_at);
                return d.getFullYear() === year && d.getMonth() === month && d.getDate() === day;
            });
        },

        prevMonth() {
            if (this.pickerMonth === 0) {
                this.pickerMonth = 11;
                this.pickerYear--;
            } else {
                this.pickerMonth--;
            }
            this.generatePickerDays();
        },

        nextMonth() {
            if (this.pickerMonth === 11) {
                this.pickerMonth = 0;
                this.pickerYear++;
            } else {
                this.pickerMonth++;
            }
            this.generatePickerDays();
        },

        getPickerMonthName() {
            const months = [
                'January', 'February', 'March', 'April', 'May', 'June',
                'July', 'August', 'September', 'October', 'November', 'December'
            ];
            return months[this.pickerMonth];
        },

        async scrollToDate(dateString) {
            if (!dateString) return;
            const parts = dateString.split('-');
            const targetY = parseInt(parts[0]);
            const targetM = parseInt(parts[1]) - 1;
            const targetD = parseInt(parts[2]);

            // Helper function to find message index in the current array
            const findMsgIndex = (arr) => {
                for (let i = 0; i < arr.length; i++) {
                    const msg = arr[i];
                    if (!msg.created_at) continue;
                    const msgDate = new Date(msg.created_at);
                    const msgY = msgDate.getFullYear();
                    const msgM = msgDate.getMonth();
                    const msgD = msgDate.getDate();
                    
                    const msgCompare = new Date(msgY, msgM, msgD).getTime();
                    const targetCompare = new Date(targetY, targetM, targetD).getTime();
                    
                    if (msgCompare >= targetCompare) {
                        return i;
                    }
                }
                return -1;
            };

            let foundIndex = findMsgIndex(this.messages);

            // If not found in currently loaded list, let's fetch all messages from the database
            if (foundIndex === -1 && this.allMessagesRoute) {
                try {
                    const url = this.allMessagesRoute.replace(':id', this.conversationId ?? 0);
                    const response = await fetch(url);
                    const resData = await response.json();
                    
                    if (resData.success && resData.messages) {
                        // Normalize incoming messages
                        this.messages = resData.messages.map(m => this.normalizeEvent(m));
                        // Re-format times
                        this.refreshTimes();
                        
                        // Find index again in the complete list
                        foundIndex = findMsgIndex(this.messages);
                    }
                } catch (err) {
                    console.error('[Chat] Failed to fetch historical messages:', err);
                }
            }

            if (foundIndex !== -1) {
                const msg = this.messages[foundIndex];
                const msgIdentifier = msg.id ?? foundIndex;
                this.highlightedMessageId = msg.id;
                
                this.$nextTick(() => {
                    const el = document.getElementById(`msg-container-${msgIdentifier}`);
                    if (el) {
                        el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        setTimeout(() => {
                            if (this.highlightedMessageId === msg.id) {
                                this.highlightedMessageId = null;
                            }
                        }, 2500);
                    }
                });
            } else {
                alert("No messages found on or after this date.");
            }
        },

        /* ── Init ──────────────────────────────────── */
        init() {
            const root = document.getElementById('chat-root');
            const raw  = root.dataset.messages ? JSON.parse(root.dataset.messages) : [];
            this.messages        = raw.reverse();
            this.conversationId  = root.dataset.conversationId ? JSON.parse(root.dataset.conversationId) : null;
            window.currentConversationId = this.conversationId;
            this.authId          = root.dataset.authId ? JSON.parse(root.dataset.authId) : null;
            this.csrfToken       = root.dataset.csrf;
            this.sendRoute       = root.dataset.sendRoute;
            this.allMessagesRoute = root.dataset.allMessagesRoute;
            this.deleteRoute     = root.dataset.deleteRoute;
            this.approximateLocationRoute = root.dataset.approximateLocationRoute;
            this.eventLocation   = root.dataset.eventLocation ? JSON.parse(root.dataset.eventLocation) : null;

            window.addEventListener('online-users-updated', (e) => {
                this.onlineUsers = e.detail;
            });

            /* Compute initial formatted_times */
            this.refreshTimes();
            setInterval(() => this.refreshTimes(), 60000);

            /* Real-time */
            this.connectEcho();

            /* Scroll to bottom */
            if (this.conversationId) this.scrollBottom();

            /* Sidebar search filter */
            document.getElementById('sidebar-search')?.addEventListener('input', (e) => {
                const q = e.target.value.toLowerCase().trim();
                document.querySelectorAll('#conv-list .conv-link').forEach(el => {
                    el.style.display = !q || el.textContent.toLowerCase().includes(q) ? '' : 'none';
                });
            });
        },

        /* ── Timestamp helper ──────────────────────── */
        refreshTimes() {
            const now = Date.now();
            this.messages.forEach(m => {
                if (!m.created_at) return;
                const diff = Math.floor((now - new Date(m.created_at)) / 1000);
                if      (diff < 60)    m.formatted_time = 'Just now';
                else if (diff < 3600)  m.formatted_time = Math.floor(diff / 60) + 'm ago';
                else if (diff < 86400) m.formatted_time = Math.floor(diff / 3600) + 'h ago';
                else                   m.formatted_time = Math.floor(diff / 86400) + 'd ago';
            });
        },

        /* ── Echo / WebSocket ──────────────────────── */
        connectEcho() {
            const echo = window.Echo;
            if (!echo || typeof echo.private !== 'function') {
                this._echoTries = (this._echoTries || 0) + 1;
                if (this._echoTries > 8) {
                    this.connectionStatus = 'offline';
                    console.warn('[Chat] Echo instance unavailable after 8 checks.');
                    return;
                }
                const delayMs = Math.min(8000, 500 * Math.pow(2, this._echoTries - 1));
                console.warn(`[Chat] Waiting for Echo (${this._echoTries}/8); retry in ${delayMs}ms`);
                setTimeout(() => this.connectEcho(), delayMs);
                return;
            }
            this._echoTries = 0;

            const conn = echo.connector?.pusher?.connection;
            if (conn) {
                this.connectionStatus = conn.state === 'connected' ? 'connected' : 'connecting';
                if (!this._echoStateBound) {
                    this._echoStateBound = true;
                    conn.bind('state_change', ({ current }) => {
                        this.connectionStatus = current === 'connected'
                            ? 'connected'
                            : (current === 'connecting' || current === 'initialized' ? 'connecting' : 'offline');
                    });
                }
            } else {
                this.connectionStatus = 'connected';
            }

            /* Active conversation channel */
            if (this.conversationId) {
                echo.private(`conversation.${this.conversationId}`)
                    .listen('.message.sent', (e) => {
                        if (this.seenIds.has(e.id)) return;
                        this.seenIds.add(e.id);
                        if (!this.messages.find(m => m.id === e.id)) {
                            this.messages.push(this.normalizeEvent(e));
                            this.scrollBottom();
                            this.updateSidebar(e, false);
                        }
                    })
                    .listen('.message.deleted', (e) => {
                        this.messages = this.messages.filter(m => m.id !== e.id);
                    });
            }

            /* Background / global user channel */
            echo.private(`App.Models.User.${this.authId}`)
                .listen('.message.sent', (e) => {
                    if (this.seenIds.has(e.id)) return;
                    if (parseInt(e.sender?.id) === parseInt(this.authId)) return;
                    if (e.conversation_id != this.conversationId) {
                        this.seenIds.add(e.id);
                        this.updateSidebar(e, true);
                    }
                });
        },

        /* Normalize an Echo event into a message object */
        normalizeEvent(e) {
            return {
                id:                e.id,
                message:           e.message,
                user_id:           e.user_id ?? (e.sender ? e.sender.id : null),
                is_system_message: e.is_system_message || false,
                formatted_time:    e.formatted_time || 'Just now',
                created_at:        e.created_at,
                deleted_at:        e.deleted_at ?? null,
                sender:            e.sender,
                attachment_url:    e.attachment_url  || null,
                attachment_type:   e.attachment_type || null,
                latitude:          e.latitude ?? null,
                longitude:         e.longitude ?? null,
                location_label:    e.location_label ?? null,
                location_accuracy: e.location_accuracy ?? null,
                map_url:           e.map_url ?? null,
            };
        },

        /* ── Sidebar sync ──────────────────────────── */
        updateSidebar(e, isBackground) {
            const lastMsgEl = document.getElementById(`last-msg-${e.conversation_id}`);
            if (!lastMsgEl) return;

            const hasLoc = e.latitude !== null && e.latitude !== undefined && e.longitude !== null && e.longitude !== undefined;
            lastMsgEl.textContent = e.message
                ? e.message
                : (hasLoc ? '📍 Shared location' : (e.attachment_url ? '📎 Attachment' : 'New message'));

            /* Move to top of list */
            const convLink = lastMsgEl.closest('a');
            if (convLink?.parentElement && convLink.parentElement.firstElementChild !== convLink) {
                convLink.parentElement.prepend(convLink);
            }

            if (isBackground) {
                lastMsgEl.classList.add('font-semibold', 'text-slate-900');
                lastMsgEl.classList.remove('text-slate-500');

                /* Unread badge */
                let badge = convLink?.querySelector('span.bg-blue-600');
                if (badge) {
                    badge.textContent = (parseInt(badge.textContent) || 0) + 1;
                } else if (lastMsgEl.parentElement) {
                    const b = document.createElement('span');
                    b.className = 'shrink-0 min-w-[18px] h-[18px] px-1 bg-blue-600 rounded-full text-[10px] font-bold text-white flex items-center justify-center';
                    b.textContent = '1';
                    lastMsgEl.parentElement.appendChild(b);
                }
            }
        },

        /* ── File handling ─────────────────────────── */
        handleFile(event) {
            const file = event.target.files[0];
            if (!file) return;
            if (file.size > 5 * 1024 * 1024) {
                alert('File is too large. Maximum allowed size is 5 MB.');
                event.target.value = '';
                return;
            }
            this.attachmentFile      = file;
            this.attachmentName      = file.name;
            this.attachmentSizeLabel = (file.size / 1024).toFixed(1) + ' KB';
            this.attachmentIsImage   = file.type.startsWith('image/');

            if (this.attachmentIsImage) {
                const reader = new FileReader();
                reader.onload = (ev) => { this.attachmentPreview = ev.target.result; };
                reader.readAsDataURL(file);
            } else {
                this.attachmentPreview = 'has-file'; /* non-null truthy sentinel */
            }
        },

        clearAttachment() {
            this.attachmentFile      = null;
            this.attachmentPreview   = null;
            this.attachmentIsImage   = false;
            this.attachmentName      = '';
            this.attachmentSizeLabel = '';
            if (this.$refs.fileInput) this.$refs.fileInput.value = '';
        },

        /* ── Location handling ─────────────────────── */
        detectLocationOs() {
            const primary = (
                navigator.userAgentData?.platform ||
                navigator.platform ||
                navigator.userAgent ||
                ''
            ).toLowerCase();
            const ua = (navigator.userAgent || '').toLowerCase();

            if (primary.includes('android') || ua.includes('android')) return 'android';
            if (
                primary.includes('iphone') ||
                primary.includes('ipad') ||
                primary.includes('ipod') ||
                primary.includes('ios') ||
                ua.includes('iphone') ||
                ua.includes('ipad') ||
                (primary.includes('mac') && navigator.maxTouchPoints > 1)
            ) {
                return 'ios';
            }
            if (primary.includes('mac')) return 'macos';
            if (primary.includes('win')) return 'windows';
            return 'windows';
        },

        openLocationHelp(mode = 'full') {
            this._locationHelpPrevFocus = document.activeElement;
            this.locationHelpMode = mode === 'permission' ? 'permission' : 'full';
            this.locationHelpOs = this.detectLocationOs();
            this.diagnosticsCopyStatus = null;
            this.showLocationHelpModal = true;
            this.$nextTick(() => {
                const focusables = this.getLocationHelpFocusableElements();
                if (focusables.length) {
                    focusables[0].focus();
                } else {
                    this.$refs.locationHelpDialog?.focus();
                }
            });
        },

        closeLocationHelp() {
            if (!this.showLocationHelpModal) return;
            this.showLocationHelpModal = false;
            const prev = this._locationHelpPrevFocus;
            this._locationHelpPrevFocus = null;
            this.$nextTick(() => {
                if (prev && typeof prev.focus === 'function' && document.contains(prev)) {
                    prev.focus();
                }
            });
        },

        cycleLocationHelpOs(step) {
            const order = ['windows', 'macos', 'android', 'ios'];
            const idx = order.indexOf(this.locationHelpOs);
            const nextIdx = (idx + step + order.length) % order.length;
            this.focusLocationHelpOs(order[nextIdx]);
        },

        focusLocationHelpOs(osKey) {
            this.locationHelpOs = osKey;
            this.$nextTick(() => {
                document.getElementById(`loc-tab-${osKey}`)?.focus();
            });
        },

        getLocationHelpFocusableElements() {
            const dialog = this.$refs.locationHelpDialog;
            if (!dialog) return [];
            const selector = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';
            return Array.from(dialog.querySelectorAll(selector)).filter((el) => el.getClientRects().length > 0);
        },

        trapLocationHelpFocus(event) {
            const focusables = this.getLocationHelpFocusableElements();
            if (!focusables.length) {
                event.preventDefault();
                return;
            }
            const first = focusables[0];
            const last = focusables[focusables.length - 1];
            const active = document.activeElement;

            if (event.shiftKey) {
                if (active === first || !this.$refs.locationHelpDialog?.contains(active)) {
                    event.preventDefault();
                    last.focus();
                }
            } else if (active === last || !this.$refs.locationHelpDialog?.contains(active)) {
                event.preventDefault();
                first.focus();
            }
        },

        async copyLocationDiagnostics() {
            const detectedOs = this.detectLocationOs();
            const platform = navigator.userAgentData?.platform || navigator.platform || 'unknown';
            let permissionState = 'unavailable';
            try {
                if (navigator.permissions?.query) {
                    const status = await navigator.permissions.query({ name: 'geolocation' });
                    permissionState = status?.state || 'unknown';
                }
            } catch (e) {
                permissionState = 'unavailable';
            }

            const lines = [
                `OS: ${detectedOs} (${platform})`,
                `User-Agent: ${navigator.userAgent || 'unknown'}`,
                `Secure Context: ${String(window.isSecureContext)}`,
                `Geolocation Permission: ${permissionState}`,
                `Last Error Code: ${this.lastLocationErrorCode ?? 'none'}`,
                `Last Error Message: ${this.lastLocationErrorMessage || 'none'}`,
                `Page URL: ${window.location.href}`,
            ];

            const text = lines.join('\n');
            let copied = false;

            try {
                if (navigator.clipboard?.writeText) {
                    await navigator.clipboard.writeText(text);
                    copied = true;
                }
            } catch (e) {
                copied = false;
            }

            if (!copied) {
                try {
                    const ta = document.createElement('textarea');
                    ta.value = text;
                    ta.setAttribute('readonly', '');
                    ta.style.position = 'fixed';
                    ta.style.opacity = '0';
                    document.body.appendChild(ta);
                    ta.select();
                    copied = document.execCommand('copy');
                    document.body.removeChild(ta);
                } catch (e) {
                    copied = false;
                }
            }

            this.diagnosticsCopyStatus = copied ? 'copied' : 'failed';
            clearTimeout(this._diagnosticsCopyTimer);
            this._diagnosticsCopyTimer = setTimeout(() => {
                this.diagnosticsCopyStatus = null;
            }, 2500);
        },

        requestCurrentLocation() {
            this.showLocationMenu = false;
            this.showManualLocation = false;
            this.manualLocationError = null;
            this.locationError = null;
            this.offerManualFallback = false;
            this.offerApproximateFallback = false;
            this.locationHelpKind = null;
            this.locationHelpKind = null;

            if (!navigator.geolocation) {
                this.locationError = 'Geolocation is not supported by your browser.';
                this.offerManualFallback = true;
                return;
            }

            if (window.isSecureContext === false) {
                this.locationError = 'Sharing your location requires a secure HTTPS connection.';
                this.offerManualFallback = true;
                return;
            }

            this.locatingLocation = true;

            const onSuccess = (position) => {
                this.locatingLocation = false;
                this.offerManualFallback = false;
                this.offerApproximateFallback = false;
                this.locationHelpKind = null;
                this.lastLocationErrorCode = null;
                this.lastLocationErrorMessage = null;
                const lat = Number(position.coords.latitude.toFixed(4));
                const lng = Number(position.coords.longitude.toFixed(4));
                const acc = position.coords.accuracy !== null && position.coords.accuracy !== undefined
                    ? Number(position.coords.accuracy.toFixed(2))
                    : null;

                this.pendingLocation = {
                    latitude: lat,
                    longitude: lng,
                    location_label: 'My location',
                    location_accuracy: acc,
                    source: 'current',
                };
            };

            const onError = (err) => {
                this.locatingLocation = false;
                this.offerManualFallback = true;
                this.offerApproximateFallback = (err.code === 2 || err.code === 3);
                this.lastLocationErrorCode = err.code ?? null;
                this.lastLocationErrorMessage = err.message || null;
                this.locationHelpKind = err.code === 1
                    ? 'permission'
                    : ((err.code === 2 || err.code === 3) ? 'full' : null);
                console.warn('[Location]', err.code, err.message);
                if (err.code === 1) {
                    this.locationError = 'Location permission was denied. Enable location access in your browser settings to share your location.';
                } else if (err.code === 2) {
                    this.locationError = 'Unable to determine your current location. Please try again.';
                } else if (err.code === 3) {
                    this.locationError = 'Location request timed out. Move near a window or enable precise location, then try again.';
                } else {
                    this.locationError = 'Unable to access your location. Please try again.';
                }
            };

            navigator.geolocation.getCurrentPosition(
                onSuccess,
                (err) => {
                    if (err.code === 2 || err.code === 3) {
                        console.warn('[Location]', err.code, err.message);
                        navigator.geolocation.getCurrentPosition(
                            onSuccess,
                            onError,
                            { enableHighAccuracy: false, timeout: 20000, maximumAge: 300000 }
                        );
                        return;
                    }
                    onError(err);
                },
                { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 }
            );
        },

        selectEventLocation() {
            this.showLocationMenu = false;
            this.showManualLocation = false;
            this.manualLocationError = null;
            this.locationError = null;
            this.offerManualFallback = false;
            this.offerApproximateFallback = false;
            this.locationHelpKind = null;
            this.locationHelpKind = null;
            if (!this.eventLocation) return;

            this.pendingLocation = {
                latitude: this.eventLocation.latitude,
                longitude: this.eventLocation.longitude,
                location_label: this.eventLocation.label || 'Event venue',
                location_accuracy: null,
                source: 'event',
            };
        },

        async useApproximateLocation() {
            if (this.loadingApproximateLocation) return;
            if (!this.approximateLocationRoute) {
                this.openManualLocation();
                return;
            }

            this.loadingApproximateLocation = true;
            try {
                const response = await fetch(this.approximateLocationRoute, {
                    headers: { 'Accept': 'application/json' },
                });
                const data = await response.json();

                if (
                    response.ok &&
                    data?.success &&
                    data.latitude !== null && data.latitude !== undefined &&
                    data.longitude !== null && data.longitude !== undefined
                ) {
                    const city = String(data.city || '').trim();
                    const label = data.label || (city ? `Approximate · ${city}` : 'Approximate · Network location');
                    this.pendingLocation = {
                        latitude: Number(Number(data.latitude).toFixed(4)),
                        longitude: Number(Number(data.longitude).toFixed(4)),
                        location_label: label,
                        location_accuracy: null,
                        source: 'approximate',
                    };
                    this.locationError = null;
                    this.offerManualFallback = false;
                    this.offerApproximateFallback = false;
                    this.locationHelpKind = null;
                    this.showManualLocation = false;
                    return;
                }
            } catch (err) {
                console.warn('[Location] Approximate lookup failed', err);
            } finally {
                this.loadingApproximateLocation = false;
            }

            this.openManualLocation();
            this.manualLocationError = 'Approximate lookup unavailable. Enter coordinates manually.';
        },

        openManualLocation() {
            this.showLocationMenu = false;
            this.locationError = null;
            this.offerManualFallback = false;
            this.offerApproximateFallback = false;
            this.locationHelpKind = null;
            this.locationHelpKind = null;
            this.manualLocationError = null;
            if (!this.manualLabel) {
                this.manualLabel = 'Pinned location';
            }
            this.showManualLocation = true;
        },

        cancelManualLocation() {
            this.showManualLocation = false;
            this.manualLocationError = null;
        },

        submitManualLocation() {
            this.manualLocationError = null;
            const rawLat = String(this.manualLat ?? '').trim();
            const rawLng = String(this.manualLng ?? '').trim();

            if (rawLat === '' || rawLng === '') {
                this.manualLocationError = 'Both latitude and longitude are required.';
                return;
            }

            const lat = Number(rawLat);
            const lng = Number(rawLng);

            if (!Number.isFinite(lat) || lat < -90 || lat > 90) {
                this.manualLocationError = 'Latitude must be a number between -90 and 90.';
                return;
            }

            if (!Number.isFinite(lng) || lng < -180 || lng > 180) {
                this.manualLocationError = 'Longitude must be a number between -180 and 180.';
                return;
            }

            const label = String(this.manualLabel ?? '').trim().slice(0, 150);

            this.pendingLocation = {
                latitude: Number(lat.toFixed(4)),
                longitude: Number(lng.toFixed(4)),
                location_label: label || 'Pinned location',
                location_accuracy: null,
                source: 'manual',
            };
            this.showManualLocation = false;
            this.showLocationMenu = false;
            this.locationError = null;
            this.offerManualFallback = false;
        },

        clearLocation() {
            this.pendingLocation = null;
            this.locationError = null;
            this.offerManualFallback = false;
            this.offerApproximateFallback = false;
            this.locationHelpKind = null;
            this.locationHelpKind = null;
        },

        /* ── Textarea auto-grow ────────────────────── */
        growTA() {
            const ta = this.$refs.ta;
            if (!ta) return;
            ta.style.height = 'auto';
            ta.style.height = Math.min(ta.scrollHeight, 112) + 'px';
        },

        /* ── Send message ──────────────────────────── */
        async sendMessage() {
            if (!this.canSend()) return;

            const formData = new FormData();
            formData.append('message', this.draft);
            if (this.attachmentFile) formData.append('attachment', this.attachmentFile);
            if (this.pendingLocation) {
                formData.append('latitude', String(this.pendingLocation.latitude));
                formData.append('longitude', String(this.pendingLocation.longitude));
                if (this.pendingLocation.location_label) {
                    formData.append('location_label', this.pendingLocation.location_label);
                }
                if (this.pendingLocation.location_accuracy !== null && this.pendingLocation.location_accuracy !== undefined) {
                    formData.append('location_accuracy', String(this.pendingLocation.location_accuracy));
                }
            }

            const savedDraft = this.draft;
            const savedLocation = this.pendingLocation;
            this.draft   = '';
            this.sending = true;
            this.locationError = null;
            this.offerManualFallback = false;
            this.offerApproximateFallback = false;
            this.locationHelpKind = null;

            /* Reset textarea height */
            if (this.$refs.ta) {
                this.$refs.ta.style.height = 'auto';
            }

            try {
                const url      = this.sendRoute.replace(':id', this.conversationId ?? 0);
                const response = await fetch(url, {
                    method:  'POST',
                    headers: {
                        'X-CSRF-TOKEN': this.csrfToken,
                        'Accept':       'application/json',
                        'X-Socket-ID':  window.Echo?.socketId?.() ?? '',
                    },
                    body: formData,
                });

                const data = await response.json();

                if (data.success) {
                    this.clearAttachment();
                    this.clearLocation();
                    if (!this.messages.find(m => m.id === data.message.id)) {
                        this.messages.push({
                            id:                data.message.id,
                            message:           data.message.message,
                            user_id:           this.authId,
                            is_system_message: false,
                            created_at:        data.message.created_at,
                            deleted_at:        null,
                            formatted_time:    data.message.formatted_time || 'Just now',
                            sender:            data.message.sender ?? null,
                            attachment_url:    data.message.attachment_url  ?? null,
                            attachment_type:   data.message.attachment_type ?? null,
                            latitude:          data.message.latitude ?? null,
                            longitude:         data.message.longitude ?? null,
                            location_label:    data.message.location_label ?? null,
                            location_accuracy: data.message.location_accuracy ?? null,
                            map_url:           data.message.map_url ?? null,
                        });
                        this.scrollBottom();
                        this.updateSidebar({
                            conversation_id: this.conversationId,
                            message: data.message.message || savedDraft,
                            latitude: data.message.latitude ?? null,
                            longitude: data.message.longitude ?? null,
                        }, false);
                    }
                } else {
                    this.locationHelpKind = null;
                    this.locationError = data.error || 'Failed to send the message. Please try again.';
                    this.draft = savedDraft;
                    this.pendingLocation = savedLocation;
                }
            } catch (err) {
                console.error('[Chat] Send error:', err);
                this.locationHelpKind = null;
                this.locationError = 'Failed to send the message. Please try again.';
                this.draft = savedDraft;
                this.pendingLocation = savedLocation;
            } finally {
                this.sending = false;
                this.$nextTick(() => this.$refs.ta?.focus());
            }
        },

        async deleteMessage(msg) {
            if (!msg?.id || !this.deleteRoute) return;
            try {
                const url = this.deleteRoute.replace(':id', msg.id);
                const response = await fetch(url, {
                    method: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': this.csrfToken,
                        'Accept': 'application/json',
                        'X-Socket-ID': window.Echo?.socketId?.() ?? '',
                    },
                });
                const data = await response.json();
                if (data.success) {
                    this.messages = this.messages.filter(m => m.id !== msg.id);
                } else {
                    this.offerManualFallback = false;
                    this.offerApproximateFallback = false;
                    this.locationHelpKind = null;
                    this.locationError = data.error || 'Failed to delete message.';
                }
            } catch (err) {
                console.error('[Chat] Delete error:', err);
                this.offerManualFallback = false;
                this.offerApproximateFallback = false;
                this.locationHelpKind = null;
                this.locationError = 'Failed to delete message.';
            }
        },

        /* ── Scroll ────────────────────────────────── */
        scrollBottom() {
            this.$nextTick(() => {
                document.getElementById('msg-end')?.scrollIntoView({ behavior: 'smooth', block: 'end' });
            });
        },
    };
}

// AJAX dynamic conversation loading to prevent full page reloads
document.addEventListener('DOMContentLoaded', () => {
    // Guard: ensure we only attach this once globally
    if (window.chatAjaxLoaded) return;
    window.chatAjaxLoaded = true;

    document.addEventListener('click', (e) => {
        const link = e.target.closest('.conv-link');
        if (!link) return;
        
        e.preventDefault();
        const url = link.getAttribute('href');
        if (!url) return;

        // Use full page navigation: simple and reliable.
        // AJAX swap causes Alpine.js re-init and Echo channel conflicts.
        window.location.href = url;
    });

    window.addEventListener('popstate', () => {
        window.location.reload();
    });
});
</script>
@endsection