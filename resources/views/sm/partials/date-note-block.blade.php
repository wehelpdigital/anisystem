{{-- The day's own note (as_schedule_date_notes), one per day: at the top of a day with activities, and inside an empty
     day's row since 2026-12-21 (the owner: "add the ability to add expenses, add notes, in dates with no activity yet
     set"). Twin of the JS renderers' (buildDateGroupShell, restNoteBlockHtml) and of _refreshDateNoteUI.
     $dateKey, $noteRow; $onRest: inside an empty day's row, where it is not dragged (there are no activities to place
     it between), so its hint says so. --}}
@php $onRest = $onRest ?? false; @endphp
@php
                            // Chips, not tiles — mirrored by _refreshDateNoteUI
                            // and buildDateGroupShell in the JS renderer. The
                            // wrapper sits OUTSIDE .date-note-inner so the
                            // phone's one-line clamp trims the words, not the
                            // way into the attachments.
                            $dnMedia = collect(is_array($noteRow?->media) ? $noteRow->media : [])
                                ->map(fn ($m) => empty($m['path']) ? null : [
                                    'type' => $m['type'] ?? 'image',
                                    'path' => $m['path'],
                                    'url' => \App\Support\MediaStore::url($m['path']),
                                    'poster' => $m['poster'] ?? null,
                                    'posterUrl' => ! empty($m['poster']) ? \App\Support\MediaStore::url($m['poster']) : null,
                                    'mapUrl' => ($mapUrlByPath ?? [])[$m['path']] ?? null,
                                    // The strokes ride along in data-media (as the JS
                                    // twin's does) or re-editing the note would save
                                    // the drawing back flattened.
                                    'strokes' => ($m['type'] ?? '') === 'drawing' ? ($m['strokes'] ?? null) : null,
                                ])->filter()->values();
                        @endphp
                        <div class="date-note-block" data-date="{{ $dateKey }}" data-ids="{{ implode(',', $noteRow?->dayIds ?? []) }}" data-content="{{ $noteRow?->noteContent }}" data-media="{{ $dnMedia->toJson() }}" title="{{ $onRest ? ($boardMayNote ? 'Tap the note to read it · tap the dots for options' : $whyNoNote) : ($boardMayDragNote ? 'Drag to place it between activities · tap the dots for options' : ($boardMayNote ? 'Tap the dots for options' : $whyNoNote)) }}" @if(!$noteRow) style="display:none;" @endif><div class="date-note-inner rich-text">{!! $noteRow?->noteContent !!}</div>@if ($dnMedia->count())<div class="date-note-media">@include('sm.partials.note-attachments', ['media' => $dnMedia])</div>@endif<button type="button" class="note-kebab" title="Note options" aria-label="Note options"><svg viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="5" r="1.9"/><circle cx="12" cy="12" r="1.9"/><circle cx="12" cy="19" r="1.9"/></svg></button></div>
