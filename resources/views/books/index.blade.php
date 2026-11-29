@extends('layouts.app')
@section('title', 'Books')
@section('content')
{{-- One page, three parts: material and prompts (left), chat with the AI (middle), the book (right). Everything is filled by public/js/books.js from /books/state. --}}
<div id="bk" data-token="{{ csrf_token() }}" data-urls="{{ json_encode(['state' => route('books.state'), 'chat' => route('books.chat'), 'draft' => url('books/drafts'), 'runs' => url('books/runs'), 'refinements' => url('books/refinements'), 'chapters' => url('books/chapters')]) }}">
    <div class="bk-bar">
        <h1 class="h4 mb-0" dir="auto">{{ $book->title }}</h1><span class="pill warn">Draft</span>
        <div class="bk-prog" id="bk-prog"></div>
    </div>
    <div class="bk-tabs" id="bk-tabs">
        <button type="button" data-tab="left" aria-pressed="false">Material</button>
        <button type="button" data-tab="mid" aria-pressed="true">Chat</button>
        <button type="button" data-tab="right" aria-pressed="false">Book</button>
    </div>
    <div class="bk-work">
        <section class="bk-panel" id="bk-left" aria-label="Material and prompts">
            <div class="bk-ph"><h2>Material</h2><span class="muted">pick a post</span></div>
            <div class="px-3 pb-2"><input type="search" id="bk-q" class="form-control form-control-sm" placeholder="Search your posts" dir="auto" aria-label="Search posts"></div>
            <div class="bk-pb" id="bk-leftbody"></div>
        </section>
        <section class="bk-panel show" id="bk-mid" aria-label="Chat with the AI">
            <div class="bk-ph flex-wrap"><h2>Chat</h2><span class="muted">the AI suggests, you decide</span><div class="ms-auto small d-flex gap-3 flex-wrap align-items-center" id="bk-mode"></div></div>
            <div class="bk-ctx" id="bk-ctx"></div>
            <div class="bk-chat" id="bk-chat" aria-live="polite"></div>
            <div class="bk-composer">
                <div class="bk-quick" id="bk-quick"></div>
                <textarea id="bk-msg" rows="2" class="form-control" dir="auto" placeholder="Ask the AI, for example: go deeper on the second paragraph"></textarea>
                <div class="d-flex gap-2 align-items-center"><span class="muted flex-grow-1">Nothing is saved until you press Save as chapter.</span>
                    <button type="button" class="btn btn-primary btn-sm rounded-pill px-3" id="bk-send">Send</button></div>
            </div>
        </section>
        <section class="bk-panel" id="bk-right" aria-label="The book">
            <div class="bk-ph"><h2>The book</h2><span class="muted" id="bk-count"></span></div>
            <div class="bk-pb" id="bk-rightbody"></div>
        </section>
    </div>
</div>
<script src="{{ asset('js/books.js') }}?v={{ filemtime(public_path('js/books.js')) }}"></script>
<script src="{{ asset('js/books-refine.js') }}?v={{ filemtime(public_path('js/books-refine.js')) }}"></script>
@endsection
