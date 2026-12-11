<?php

declare(strict_types=1);

namespace App\Domain\Shared\Storage;

use DOMAttr;
use DOMDocument;
use DOMElement;
use DOMNode;

final class SvgSanitizer
{
    public const NAMESPACE = 'http://www.w3.org/2000/svg';

    public const SIDE = 512;

    private const ELEMENTS = [
        'svg', 'g', 'defs', 'title', 'desc', 'symbol', 'use', 'style',
        'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon',
        'text', 'tspan', 'textPath',
        'linearGradient', 'radialGradient', 'stop', 'clipPath', 'mask', 'pattern', 'marker',
        'filter', 'feBlend', 'feColorMatrix', 'feComponentTransfer', 'feComposite', 'feDropShadow', 'feFlood', 'feFuncA', 'feFuncB', 'feFuncG', 'feFuncR',
        'feGaussianBlur', 'feMerge', 'feMergeNode', 'feMorphology', 'feOffset',
    ];

    private const ATTRIBUTES = [
        'id', 'class', 'style', 'transform', 'd', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'cx', 'cy', 'r', 'rx', 'ry', 'fx', 'fy', 'fr',
        'width', 'height', 'viewBox', 'preserveAspectRatio', 'points', 'pathLength', 'version', 'xml:space', 'overflow', 'display', 'visibility', 'color',
        'fill', 'fill-opacity', 'fill-rule', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit', 'stroke-dasharray', 'stroke-dashoffset', 'stroke-opacity',
        'opacity', 'clip-path', 'clip-rule', 'clipPathUnits', 'mask', 'maskUnits', 'maskContentUnits', 'filter', 'filterUnits', 'primitiveUnits',
        'offset', 'stop-color', 'stop-opacity', 'gradientUnits', 'gradientTransform', 'spreadMethod',
        'patternUnits', 'patternContentUnits', 'patternTransform', 'markerWidth', 'markerHeight', 'markerUnits', 'refX', 'refY', 'orient',
        'font-family', 'font-size', 'font-weight', 'font-style', 'font-variant', 'text-anchor', 'dominant-baseline', 'alignment-baseline', 'baseline-shift', 'letter-spacing', 'word-spacing', 'text-decoration',
        'dx', 'dy', 'rotate', 'textLength', 'lengthAdjust', 'startOffset',
        'in', 'in2', 'result', 'mode', 'values', 'type', 'operator', 'k1', 'k2', 'k3', 'k4', 'stdDeviation', 'radius', 'flood-color', 'flood-opacity',
        'tableValues', 'slope', 'intercept', 'amplitude', 'exponent',
        'vector-effect', 'shape-rendering', 'paint-order', 'isolation', 'mix-blend-mode', 'href', 'xlink:href',
    ];

    private const FRAGMENT = '/^#[A-Za-z_][\w.\-:]*$/';

    public function clean(string $raw): ?string
    {
        if ($raw === '' || preg_match('/<!DOCTYPE|<!ENTITY/i', $raw) === 1) {
            return null;
        }

        $previous = libxml_use_internal_errors(true);
        $dom = new DOMDocument;
        $loaded = $dom->loadXML($raw, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $dom->documentElement;

        if (! $loaded || $dom->doctype !== null || $root === null || $root->localName !== 'svg' || ! in_array($root->namespaceURI, [self::NAMESPACE, null], true)) {
            return null;
        }

        foreach (iterator_to_array($dom->childNodes) as $node) {
            if ($node !== $root) {
                $dom->removeChild($node);
            }
        }

        $this->scrub($root);

        if ($root->namespaceURI === null) {
            $root->setAttribute('xmlns', self::NAMESPACE);
        }

        $output = $dom->saveXML($root);

        return is_string($output) ? '<?xml version="1.0" encoding="UTF-8"?>'."\n".$output : null;
    }

    public function size(string $svg): ?array
    {
        $previous = libxml_use_internal_errors(true);
        $dom = new DOMDocument;
        $loaded = $dom->loadXML($svg, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $dom->documentElement;

        if (! $loaded || $root === null) {
            return null;
        }

        $box = preg_split('/[\s,]+/', trim($root->getAttribute('viewBox'))) ?: [];
        [$width, $height] = count($box) === 4 && is_numeric($box[2]) && is_numeric($box[3])
            ? [(float) $box[2], (float) $box[3]]
            : [$this->length($root->getAttribute('width')), $this->length($root->getAttribute('height'))];

        if ($width <= 0 || $height <= 0) {
            return null;
        }

        $scale = self::SIDE / max($width, $height);

        return [max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale))];
    }

    private function scrub(DOMElement $element): void
    {
        foreach (iterator_to_array($element->childNodes) as $child) {
            if ($child instanceof DOMElement) {
                if (! $this->allowedElement($child)) {
                    $element->removeChild($child);

                    continue;
                }

                $this->scrub($child);

                continue;
            }

            if (! in_array($child->nodeType, [XML_TEXT_NODE, XML_CDATA_SECTION_NODE], true)) {
                $element->removeChild($child);
            }
        }

        if ($element->localName === 'style' && ! $this->safeCss((string) $element->textContent)) {
            $element->parentNode?->removeChild($element);

            return;
        }

        foreach (iterator_to_array($element->attributes) as $attribute) {
            if (! $this->allowedAttribute($attribute)) {
                $element->removeAttributeNode($attribute);
            }
        }
    }

    private function allowedElement(DOMNode $node): bool
    {
        return in_array($node->namespaceURI, [self::NAMESPACE, null], true) && in_array((string) $node->localName, self::ELEMENTS, true);
    }

    private function allowedAttribute(DOMAttr $attribute): bool
    {
        $name = $attribute->nodeName;
        $value = trim((string) $attribute->value);

        if (str_starts_with(strtolower($name), 'on') || ! in_array($name, self::ATTRIBUTES, true)) {
            return false;
        }

        if (preg_match('/javascript:|vbscript:|data:|expression\s*\(/i', $value) === 1) {
            return false;
        }

        if (in_array($name, ['href', 'xlink:href'], true)) {
            return preg_match(self::FRAGMENT, $value) === 1;
        }

        if ($name === 'style') {
            return $this->safeCss($value);
        }

        return $this->onlyFragmentUrls($value);
    }

    private function safeCss(string $css): bool
    {
        if (preg_match('/@import|javascript:|vbscript:|expression\s*\(|behavior\s*:|-moz-binding|<\//i', $css) === 1) {
            return false;
        }

        return $this->onlyFragmentUrls($css);
    }

    private function onlyFragmentUrls(string $value): bool
    {
        preg_match_all('/url\s*\(\s*([\'"]?)(.*?)\1\s*\)/i', $value, $matches);

        foreach ($matches[2] as $target) {
            if (preg_match(self::FRAGMENT, trim($target)) !== 1) {
                return false;
            }
        }

        return preg_match_all('/url\s*\(/i', $value) === count($matches[2]);
    }

    private function length(string $value): float
    {
        return preg_match('/^\s*([0-9]*\.?[0-9]+)\s*(px)?\s*$/i', $value, $match) === 1 ? (float) $match[1] : 0.0;
    }
}
