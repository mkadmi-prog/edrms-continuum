<?php

namespace App\Contracts;

/**
 * Engine that reads a text and SUGGESTS headings of the classification scheme.
 *
 * An engine only returns suggestions: it has no access to documents, folders
 * or retention rules, and cannot declare, transfer or destroy anything.
 */
interface ClassificationAssistant
{
    /** Name stored with every suggestion, e.g. "local-lexical". */
    public function name(): string;

    public function version(): string;

    /** Parameters stored with every suggestion, so that it can be reproduced. */
    public function parameters(): array;

    /**
     * @param  array<int, array{id:int, code:string, titles:array<int,string>, ancestors:array<int,string>}>  $headings
     * @param  array<int, array{code:string, text:string}>  $examples  decisions already validated by archivists
     * @return array<int, array{id:int, code:string, score:float, confidence:string, terms:array<int,string>, examples:int}>
     */
    public function suggest(string $title, string $text, array $headings, array $examples = [], int $limit = 3): array;
}
