@props(['level'])
<span class="badge conf-{{ (int) $level }}">{{ __(config('edrms.confidentiality')[(int) $level] ?? '?') }}</span>
