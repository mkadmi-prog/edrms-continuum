@extends('layouts.app')
@section('title', __('Classification assistant'))
@section('content')
<div class="page-head">
    <div class="titles">
        <h1>{{ __('Classification assistant') }} <x-norm key="assistant" /></h1>
        <p class="muted">{{ __('The assistant reads a text and suggests up to three codes of the classification scheme. You decide. It runs on this site: no text is sent elsewhere.') }}</p>
    </div>
    <div class="actions">@can('assistant.supervise')<a class="btn" href="{{ route('assistant.export') }}">{{ __('Export the decisions (CSV)') }}</a>@endcan</div>
</div>

<form method="post" action="{{ route('assistant.store') }}" enctype="multipart/form-data" class="card stack">
    @csrf
    @if ($document)
        <input type="hidden" name="document_id" value="{{ $document->id }}">
        <div>{{ __('Document') }}: <a class="mono" href="{{ route('documents.show', $document) }}">{{ $document->identifier }}</a> {{ $document->title }}</div>
    @endif
    <div class="field"><label class="req" for="title">{{ __('Subject or title') }}</label><input id="title" name="title" type="text" maxlength="255" dir="auto" value="{{ old('title', $document?->title) }}" required></div>
    <div class="field"><label for="text">{{ __('Text of the document') }}</label>
        <textarea id="text" name="text" rows="9" maxlength="60000" dir="auto" placeholder="{{ __('Paste the text here, or choose a file below') }}">{{ old('text', $documentText) }}</textarea></div>
    <div class="row">
        <div class="field"><label for="file">{{ __('Or read it from a file') }}</label><input id="file" name="file" type="file" accept=".pdf,.docx,.txt">
            <div class="hint" id="file-hint">{{ __('PDF containing text, Word (.docx) or .txt. The file itself is not kept.') }}</div></div>
        <div class="field"><span class="label">{{ __('How do you want to work?') }}</span>
            <label class="check"><input type="radio" name="mode" value="assisted" @checked(old('mode', 'assisted') === 'assisted')> {{ __('With the suggestions') }}</label>
            <label class="check"><input type="radio" name="mode" value="alone" @checked(old('mode') === 'alone')> {{ __('Alone: I decide first, the suggestions are shown afterwards') }}</label></div>
    </div>
    <div class="hint">{{ __('Do not paste personal or confidential information in the demonstration: it is a public site.') }}</div>
    <div><button class="btn btn-primary" id="go">{{ __('Read and suggest') }}</button></div>
</form>

<div class="kpi" style="margin-block-end:1rem">
    <div class="card"><div class="n">{{ $stats['decisions'] }}</div><div class="muted">{{ __('decisions recorded') }}</div></div>
    <div class="card"><div class="n">{{ $stats['accepted'] === null ? '—' : $stats['accepted'].' %' }}</div><div class="muted">{{ __('suggestions accepted') }}</div></div>
    <div class="card"><div class="n">{{ $stats['agreement'] === null ? '—' : $stats['agreement'].' %' }}</div><div class="muted">{{ __('same code as the first suggestion, when deciding alone') }}</div></div>
    <div class="card"><div class="n">{{ $stats['time_assisted'] === null ? '—' : round($stats['time_assisted']).' s' }} / {{ $stats['time_alone'] === null ? '—' : round($stats['time_alone']).' s' }}</div><div class="muted">{{ __('median time, with / without suggestions') }}</div></div>
</div>

<div class="card">
    <div class="card-head"><h2>{{ __('Latest decisions') }}</h2>
        <span class="muted" style="font-size:.82rem">{{ $learning ? __('Learning is on: :n validated examples.', ['n' => $examples]) : __('Learning is off: results are frozen.') }}</span></div>
    <div class="table-wrap"><table>
        <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Title') }}</th><th>{{ __('First suggestion') }}</th><th>{{ __('Decision') }}</th><th>{{ __('Final code') }}</th><th>{{ __('Decided by') }}</th></tr></thead>
        <tbody>
        @forelse ($rows as $r)
            <tr>
                <td style="white-space:nowrap">{{ $r->suggested_at->format('Y-m-d H:i') }}</td>
                <td dir="auto"><a href="{{ route('assistant.show', $r) }}">{{ $r->title }}</a></td>
                <td class="mono">{{ $r->isDecided() || $r->mode === 'assisted' ? ($r->suggestions[0]['code'] ?? '—') : '•••' }}</td>
                <td>{{ $r->decisionLabel() }}</td>
                <td class="mono">{{ $r->final_code ?? '—' }}</td>
                <td>{{ $r->user_name }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="muted">{{ __('No decision yet.') }}</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $rows->links() }}
</div>

{{-- The text of a PDF is read in the browser: nothing to install on the server. --}}
<script type="module">
const input = document.getElementById('file'), area = document.getElementById('text'), hint = document.getElementById('file-hint'),
      title = document.getElementById('title'), go = document.getElementById('go');
const say = {reading: @json(__('Reading the PDF…')), done: @json(__('Text read from the PDF. Check it before continuing.')), none: @json(__('This PDF contains no text (scanned image). Paste the text instead.'))};
async function readPdf(source) {
    go.disabled = true; hint.textContent = say.reading;
    try {
        const pdfjs = await import(@json(asset('js/pdfjs/pdf.min.js')));
        pdfjs.GlobalWorkerOptions.workerSrc = @json(asset('js/pdfjs/pdf.worker.min.js'));
        const pdf = await pdfjs.getDocument({...source, isEvalSupported: false}).promise;
        let text = '';
        for (let n = 1; n <= Math.min(pdf.numPages, 20) && text.length < 50000; n++) {
            const page = await (await pdf.getPage(n)).getTextContent();
            text += page.items.map(i => i.str + (i.hasEOL ? '\n' : '')).join('') + '\n';
        }
        text = text.normalize('NFKC').trim();
        if (text.length < 10) { hint.textContent = say.none; return false; }
        area.value = (area.value.trim() + '\n' + text).trim().slice(0, 60000);
        hint.textContent = say.done;
        return true;
    } catch (e) { hint.textContent = say.none; return false; } finally { go.disabled = false; }
}
input.addEventListener('change', async () => {
    const f = input.files[0];
    if (!f) { return; }
    if (!title.value) { title.value = f.name.replace(/\.[^.]+$/, ''); }
    if (/\.pdf$/i.test(f.name)) { await readPdf({data: await f.arrayBuffer()}); input.value = ''; }
});
@if ($pdfUrl && ! old('title'))
readPdf({url: @json($pdfUrl)});
@endif
</script>
@endsection
