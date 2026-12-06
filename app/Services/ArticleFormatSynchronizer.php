<?php

namespace App\Services;

use App\Support\HtmlSanitizer;
use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Menyalin format artikel ke pasangan terjemahannya tanpa mengganti teks bahasa target.
 *
 * Teks dipetakan berdasarkan urutan text node pada blok yang sama. Jika jumlah text node berbeda,
 * format dominan pada blok sumber diterapkan ke seluruh teks target. Tabel dibatasi pada struktur
 * baris/kolom yang sama agar isi bahasa target tidak tertukar.
 */
class ArticleFormatSynchronizer
{
    /** @return array{html:string, changed:bool, warnings:string[]} */
    public function sync(string $sourceHtml, string $targetHtml): array
    {
        if (trim($sourceHtml) === '' || trim($targetHtml) === '') {
            return ['html' => $targetHtml, 'changed' => false, 'warnings' => []];
        }

        [$sourceDoc, $sourceRoot] = $this->load($sourceHtml);
        [$targetDoc, $targetRoot] = $this->load($targetHtml);
        if (! $sourceRoot || ! $targetRoot) {
            return ['html' => $targetHtml, 'changed' => false, 'warnings' => ['Invalid article HTML.']];
        }

        $warnings = [];
        $this->syncList($sourceDoc, $sourceRoot, $targetDoc, $targetRoot, $warnings);
        $html = HtmlSanitizer::clean($this->innerHtml($targetDoc, $targetRoot));

        return ['html' => $html, 'changed' => $html !== $targetHtml, 'warnings' => $warnings];
    }

    private function syncList(
        DOMDocument $sourceDoc,
        DOMNode $sourceParent,
        DOMDocument $targetDoc,
        DOMNode $targetParent,
        array &$warnings
    ): void {
        $sourceNodes = $this->contentNodes($sourceParent);
        $targetNodes = $this->contentNodes($targetParent);
        $operations = $this->align($sourceNodes, $targetNodes);
        $result = [];

        foreach ($operations as $operation) {
            if ($operation['type'] === 'target') {
                if ($this->signature($operation['target']) === 'image') {
                    $warnings[] = 'Removed an image-only block from the paired article.';
                    continue;
                }
                $result[] = $operation['target'];
                continue;
            }

            if ($operation['type'] === 'source') {
                if ($this->signature($operation['source']) === 'image') {
                    $result[] = $targetDoc->importNode($operation['source'], true);
                } else {
                    $warnings[] = 'Skipped a new text block because no target-language counterpart exists.';
                }
                continue;
            }

            $source = $operation['source'];
            $target = $operation['target'];
            if ($this->signature($source) !== $this->signature($target)) {
                $result[] = $target;
                $warnings[] = 'Skipped a block with mismatched structure.';
                continue;
            }

            $tag = strtolower($target->nodeName);
            if (in_array($tag, ['ul', 'ol'], true)) {
                $this->syncLists($sourceDoc, $source, $targetDoc, $target, $warnings);
            } elseif ($tag === 'table') {
                $this->syncTable($sourceDoc, $source, $targetDoc, $target, $warnings);
            } else {
                $this->syncSimpleBlock($sourceDoc, $source, $targetDoc, $target, $warnings);
            }
            $result[] = $target;
        }

        while ($targetParent->firstChild) {
            $targetParent->removeChild($targetParent->firstChild);
        }
        foreach ($result as $node) {
            $targetParent->appendChild($node);
        }
    }

    private function syncLists(
        DOMDocument $sourceDoc,
        DOMElement $source,
        DOMDocument $targetDoc,
        DOMElement $target,
        array &$warnings
    ): void {
        $this->copyStyle($source, $target);
        $sourceItems = $this->childrenByTag($source, 'li');
        $targetItems = $this->childrenByTag($target, 'li');
        if (count($sourceItems) !== count($targetItems)) {
            $warnings[] = 'List item counts differ; only matching items were updated.';
        }

        foreach ($sourceItems as $index => $sourceItem) {
            if (! isset($targetItems[$index])) {
                continue;
            }
            $this->syncSimpleBlock($sourceDoc, $sourceItem, $targetDoc, $targetItems[$index], $warnings);
        }
    }

    private function syncTable(
        DOMDocument $sourceDoc,
        DOMElement $source,
        DOMDocument $targetDoc,
        DOMElement $target,
        array &$warnings
    ): void {
        $this->copyStyle($source, $target);
        $sourceRows = $this->descendantsByTag($source, 'tr');
        $targetRows = $this->descendantsByTag($target, 'tr');
        if (count($sourceRows) !== count($targetRows)) {
            $warnings[] = 'Table row counts differ; table content was not synchronized.';

            return;
        }

        foreach ($sourceRows as $rowIndex => $sourceRow) {
            $sourceCells = $this->cellChildren($sourceRow);
            $targetCells = $this->cellChildren($targetRows[$rowIndex]);
            if (count($sourceCells) !== count($targetCells)) {
                $warnings[] = 'Table column counts differ; one or more table rows were not synchronized.';
                continue;
            }
            foreach ($sourceCells as $cellIndex => $sourceCell) {
                $this->syncSimpleBlock($sourceDoc, $sourceCell, $targetDoc, $targetCells[$cellIndex], $warnings);
            }
        }
    }

    private function syncSimpleBlock(
        DOMDocument $sourceDoc,
        DOMElement $source,
        DOMDocument $targetDoc,
        DOMElement $target,
        array &$warnings
    ): void {
        $this->copyStyle($source, $target);
        foreach (['colspan', 'rowspan', 'start'] as $attribute) {
            if ($source->hasAttribute($attribute)) {
                $target->setAttribute($attribute, $source->getAttribute($attribute));
            } else {
                $target->removeAttribute($attribute);
            }
        }

        $sourceClone = $source->cloneNode(true);
        $targetTexts = $this->textNodes($target);
        $sourceTexts = $this->textNodes($sourceClone);

        if ($sourceTexts && $targetTexts) {
            if (count($sourceTexts) === count($targetTexts)) {
                foreach ($sourceTexts as $index => $textNode) {
                    $textNode->nodeValue = $targetTexts[$index]->nodeValue ?? '';
                }
            } else {
                $targetText = trim((string) $target->textContent);
                $totalLength = array_sum(array_map(
                    fn (DOMNode $textNode) => max(1, mb_strlen((string) $textNode->nodeValue)),
                    $sourceTexts
                ));
                $targetLength = mb_strlen($targetText);
                $offset = 0;
                $used = 0;
                foreach ($sourceTexts as $index => $textNode) {
                    $weight = max(1, mb_strlen((string) $textNode->nodeValue));
                    $used += $weight;
                    $nextOffset = $index === count($sourceTexts) - 1
                        ? $targetLength
                        : (int) floor(($used / $totalLength) * $targetLength);
                    $textNode->nodeValue = mb_substr($targetText, $offset, max(0, $nextOffset - $offset));
                    $offset = $nextOffset;
                }
                $warnings[] = 'Inline text structure differed; formatting positions were mapped proportionally.';
            }
        } elseif (! $sourceTexts && $targetTexts && $this->containsImage($source)) {
            // Blok gambar saja: teks tambahan pada target dibiarkan tidak disalin karena format sumber tidak punya teks.
        }

        while ($target->firstChild) {
            $target->removeChild($target->firstChild);
        }
        foreach ($sourceClone->childNodes as $child) {
            $target->appendChild($targetDoc->importNode($child, true));
        }
    }

    private function copyStyle(DOMElement $source, DOMElement $target): void
    {
        if ($source->hasAttribute('style')) {
            $target->setAttribute('style', $source->getAttribute('style'));
        } else {
            $target->removeAttribute('style');
        }
    }

    /** @return array<int, array{type:string, source?:DOMNode, target?:DOMNode}> */
    private function align(array $source, array $target): array
    {
        $m = count($source);
        $n = count($target);
        $dp = array_fill(0, $m + 1, array_fill(0, $n + 1, 0));

        for ($i = $m - 1; $i >= 0; $i--) {
            for ($j = $n - 1; $j >= 0; $j--) {
                $dp[$i][$j] = $this->signature($source[$i]) === $this->signature($target[$j])
                    ? 1 + $dp[$i + 1][$j + 1]
                    : max($dp[$i + 1][$j], $dp[$i][$j + 1]);
            }
        }

        $ops = [];
        $i = 0;
        $j = 0;
        while ($i < $m || $j < $n) {
            if ($i < $m && $j < $n && $this->signature($source[$i]) === $this->signature($target[$j])) {
                $ops[] = ['type' => 'match', 'source' => $source[$i], 'target' => $target[$j]];
                $i++;
                $j++;
            } elseif ($j < $n && ($i >= $m || $dp[$i][$j + 1] > $dp[$i + 1][$j])) {
                $ops[] = ['type' => 'target', 'target' => $target[$j]];
                $j++;
            } else {
                $ops[] = ['type' => 'source', 'source' => $source[$i]];
                $i++;
            }
        }

        return $ops;
    }

    private function signature(DOMNode $node): string
    {
        if (! $node instanceof DOMElement) {
            return '#text';
        }
        $tag = strtolower($node->nodeName);
        if ($tag === 'p' && trim((string) $node->textContent) === '' && $this->containsImage($node)) {
            return 'image';
        }

        return $tag;
    }

    private function containsImage(DOMNode $node): bool
    {
        if ($node instanceof DOMElement && strtolower($node->nodeName) === 'img') {
            return true;
        }
        foreach ($node->childNodes as $child) {
            if ($this->containsImage($child)) {
                return true;
            }
        }

        return false;
    }

    /** @return DOMNode[] */
    private function contentNodes(DOMNode $parent): array
    {
        return array_values(array_filter(
            iterator_to_array($parent->childNodes),
            fn (DOMNode $node) => $node instanceof DOMElement
                || ($node->nodeType === XML_TEXT_NODE && trim((string) $node->nodeValue) !== '')
        ));
    }

    /** @return DOMElement[] */
    private function childrenByTag(DOMElement $parent, string $tag): array
    {
        return array_values(array_filter(
            iterator_to_array($parent->childNodes),
            fn (DOMNode $node) => $node instanceof DOMElement && strtolower($node->nodeName) === $tag
        ));
    }

    /** @return DOMElement[] */
    private function descendantsByTag(DOMElement $parent, string $tag): array
    {
        $out = [];
        foreach ($parent->getElementsByTagName($tag) as $node) {
            $out[] = $node;
        }

        return $out;
    }

    /** @return DOMElement[] */
    private function cellChildren(DOMElement $row): array
    {
        return array_values(array_filter(
            iterator_to_array($row->childNodes),
            fn (DOMNode $node) => $node instanceof DOMElement && in_array(strtolower($node->nodeName), ['td', 'th'], true)
        ));
    }

    /** @return DOMNode[] */
    private function textNodes(DOMNode $node): array
    {
        $out = [];
        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE && trim((string) $child->nodeValue) !== '') {
                $out[] = $child;
            } else {
                array_push($out, ...$this->textNodes($child));
            }
        }

        return $out;
    }

    /** @return array{0:DOMDocument,1:?DOMElement} */
    private function load(string $html): array
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML(
            '<?xml encoding="UTF-8"><!DOCTYPE html><html><body><div id="format-root">'.$html.'</div></body></html>',
            LIBXML_NOERROR | LIBXML_NOWARNING
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $doc->getElementsByTagName('div')->item(0);

        return [$doc, $root];
    }

    private function innerHtml(DOMDocument $doc, DOMElement $root): string
    {
        $html = '';
        foreach ($root->childNodes as $child) {
            $html .= $doc->saveHTML($child);
        }

        return $html;
    }
}
