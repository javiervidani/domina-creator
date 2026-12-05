@extends('layouts.app')
@section('title', 'Book outline')
@section('content')
{{-- The outline of the automatic book. Filled by public/js/books-outline.js from /books/outline/data. --}}
<div id="ol" class="ol" data-token="{{ csrf_token() }}" data-urls="{{ json_encode(['data' => route('books.outline.data'), 'propose' => route('books.outline.propose'), 'save' => route('books.outline.save'), 'approve' => route('books.outline.approve'), 'build' => route('books.build.start'), 'stop' => route('books.build.stop'), 'advance' => route('books.build.advance'), 'rows' => url('books/outline/rows'), 'books' => route('books')]) }}">
    <div class="d-flex gap-2 align-items-center flex-wrap mb-2">
        <a href="{{ route('books') }}" class="small">&larr; Back to the book</a>
        <h1 class="h4 mb-0 ms-2">Book outline</h1>
    </div>
    <div id="ol-body" aria-live="polite"><div class="muted">Loading…</div></div>
</div>
<script src="{{ asset('js/books-outline.js') }}?v={{ filemtime(public_path('js/books-outline.js')) }}"></script>
@endsection
