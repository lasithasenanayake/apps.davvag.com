<?php
namespace davvag_assets;

/** A static, self-contained SVG subset. Active documents and external resources fail closed. */
final class Svg {
    public static function inspect($bytes) {
        if (!is_string($bytes) || strlen($bytes) > Rules::MAX_BYTES || preg_match('/<!DOCTYPE|<!ENTITY/i', $bytes)) throw new Fault('SVG document declarations and entities are not allowed.');
        $previous = libxml_use_internal_errors(true);
        try {
            $dom = new \DOMDocument();
            if (!$dom->loadXML($bytes, LIBXML_NONET | LIBXML_NOBLANKS) || !$dom->documentElement || $dom->documentElement->localName !== 'svg' || $dom->documentElement->namespaceURI !== 'http://www.w3.org/2000/svg') throw new Fault('Upload a valid SVG document.');
            if((new \DOMXPath($dom))->query('//processing-instruction()')->length)throw new Fault('SVG processing instructions are not allowed.');
            $elements = ['svg','g','path','rect','circle','ellipse','line','polyline','polygon','text','tspan','defs','linearGradient','radialGradient','stop','clipPath','mask','pattern','image','use','symbol','title','desc','metadata','style','textPath','marker','filter','feGaussianBlur','feDropShadow','feOffset','feBlend','feColorMatrix','feComponentTransfer','feComposite','feConvolveMatrix','feDiffuseLighting','feDisplacementMap','feDistantLight','feFlood','feFuncA','feFuncB','feFuncG','feFuncR','feMerge','feMergeNode','feMorphology','fePointLight','feSpecularLighting','feSpotLight','feTile','feTurbulence'];
            $attributes = array_flip(explode(' ', 'class role aria-label aria-labelledby aria-hidden filter filterUnits primitiveUnits stdDeviation dx dy in in2 result flood-color flood-opacity mode type values operator k1 k2 k3 k4 tableValues slope intercept amplitude exponent offset scale xChannelSelector yChannelSelector baseFrequency numOctaves seed stitchTiles radius order kernelMatrix divisor bias targetX targetY edgeMode kernelUnitLength preserveAlpha surfaceScale diffuseConstant specularConstant specularExponent limitingConeAngle azimuth elevation z pointsAtX pointsAtY pointsAtZ marker-start marker-mid marker-end markerWidth markerHeight markerUnits refX refY orient fx fy fr textLength lengthAdjust startOffset method spacing id version x y x1 x2 y1 y2 cx cy r rx ry width height viewBox preserveAspectRatio d points transform fill fill-opacity fill-rule stroke stroke-width stroke-opacity stroke-linecap stroke-linejoin stroke-dasharray stroke-dashoffset stroke-miterlimit opacity clip-path clip-rule mask style font-family font-size font-weight font-style font-stretch letter-spacing word-spacing text-anchor dominant-baseline text-decoration dx dy rotate gradientUnits gradientTransform spreadMethod offset stop-color stop-opacity patternUnits patternContentUnits patternTransform clipPathUnits maskUnits maskContentUnits overflow vector-effect color display visibility paint-order href'));
            $nodes = $dom->getElementsByTagName('*');
            if ($nodes->length > 12000) throw new Fault('This SVG is too complex.');
            $embedded = 0; $ids = [];
            foreach ($nodes as $node) {
                if ($node->namespaceURI !== 'http://www.w3.org/2000/svg' || !in_array($node->localName, $elements, true)) throw new Fault('SVG scripts, animation, HTML and unsupported elements are not allowed.');
                if($node->hasAttribute('id')) { $id=$node->getAttribute('id'); if(!preg_match('/^[A-Za-z_][A-Za-z0-9_.:-]*$/D',$id)||isset($ids[$id]))throw new Fault('SVG identifiers must be valid and unique.'); $ids[$id]=$node; }
                if ($node->localName === 'metadata' && $node->childElementCount) throw new Fault('SVG metadata must contain text only.');
                if ($node->localName === 'style') {
                    $css=$node->textContent;
                    if (preg_match('/[\\\\@<>]|(?:javascript|vbscript|https?|data|file|blob)\s*:|expression\s*\(|-moz-binding|behavior\s*:/i',$css)) throw new Fault('Unsafe SVG stylesheet.');
                    $local=preg_replace('/url\(\s*[\x22\x27]?#[A-Za-z_][A-Za-z0-9_.:-]*[\x22\x27]?\s*\)/i','',$css);
                    if(preg_match('/url\s*\(|\/\*|\*\//i',$local)) throw new Fault('SVG stylesheet resources must stay inside the image.');
                }
                foreach (iterator_to_array($node->attributes) as $attribute) {
                    if ($attribute->namespaceURI === 'http://www.w3.org/2000/xmlns/') continue;
                    if (!$attribute->namespaceURI && preg_match('/^data-[A-Za-z0-9_.-]+$/D',$attribute->localName)) continue;
                    if ($attribute->namespaceURI === 'http://www.w3.org/XML/1998/namespace' && $attribute->localName === 'space') continue;
                    if (($attribute->namespaceURI && ($attribute->namespaceURI !== 'http://www.w3.org/1999/xlink' || $attribute->localName !== 'href')) || !isset($attributes[$attribute->localName]) || str_starts_with(strtolower($attribute->localName), 'on')) throw new Fault('This SVG contains an unsupported attribute.');
                    $value = $attribute->value;
                    if ($attribute->localName === 'href') {
                        if (preg_match('/^#[A-Za-z_][A-Za-z0-9_.:-]*$/D', $value)) continue;
                        if ($node->localName !== 'image' || !preg_match('/^data:image\/(?:png|jpeg|webp);base64,([A-Za-z0-9+\/=\r\n]+)$/D', $value, $match)) throw new Fault('SVG images must be embedded; external URLs are not allowed.');
                        $image = base64_decode($match[1], true);
                        if ($image === false) throw new Fault('An embedded SVG image is invalid.');
                        Rules::raster($image);
                        $embedded += strlen($image);
                        if ($embedded > Rules::MAX_BYTES) throw new Fault('Embedded SVG images exceed the upload limit.');
                        continue;
                    }
                    if (preg_match('/[\\\\@<>]|(?:javascript|vbscript|https?|data|file|blob)\s*:|expression\s*\(/i', $value)) throw new Fault('Unsafe SVG styling or external resources are not allowed.');
                    $withoutReferences = preg_replace('/url\(\s*[\'\"]?#[A-Za-z_][A-Za-z0-9_.:-]*[\'\"]?\s*\)/i', '', $value);
                    if (preg_match('/url\s*\(|\/\*|\*\//i', $withoutReferences)) throw new Fault('SVG resource references must stay inside the image.');
                }
            }
            $root = $dom->documentElement;
            $cache=[]; self::complexity($root,$ids,[],$cache);
            $viewBox = preg_split('/[\s,]+/', trim($root->getAttribute('viewBox')));
            $width = self::dimension($root->getAttribute('width'), $viewBox[2] ?? null);
            $height = self::dimension($root->getAttribute('height'), $viewBox[3] ?? null);
            if ($width*$height > 40000000) throw new Fault('SVG image dimensions are too large.');
            $root->setAttribute('width', (string)$width); $root->setAttribute('height', (string)$height);
            return ['bytes'=>$dom->saveXML($root), 'mime_type'=>'image/svg+xml', 'extension'=>'svg', 'width_px'=>$width, 'height_px'=>$height];
        } finally { libxml_clear_errors(); libxml_use_internal_errors($previous); }
    }
    private static function dimension($value, $fallback) {
        if (!preg_match('/^([0-9]+(?:\.[0-9]+)?)(?:px)?$/D', trim($value), $match)) $number = is_numeric($fallback) ? (float)$fallback : 0;
        else $number = (float)$match[1];
        if (!is_finite($number) || $number < 1 || $number > 8192) throw new Fault('SVG needs dimensions or a viewBox between 1 and 8192 pixels.');
        return (int)ceil($number);
    }
    private static function complexity($node,$ids,$stack,&$cache) {
        $count=1;
        if($node->localName==='use') {
            $reference=$node->getAttribute('href') ?: $node->getAttributeNS('http://www.w3.org/1999/xlink','href');
            $id=substr($reference,1);
            if(!$id||!isset($ids[$id])||in_array($id,$stack,true))throw new Fault('SVG symbol references must be local, resolvable and non-recursive.');
            if(!isset($cache[$id]))$cache[$id]=self::complexity($ids[$id],$ids,array_merge($stack,[$id]),$cache);
            $count+=$cache[$id];
        }
        foreach($node->childNodes as$child)if($child instanceof \DOMElement)$count+=self::complexity($child,$ids,$stack,$cache);
        if($count>100000)throw new Fault('SVG symbol expansion is too complex.');
        return $count;
    }
}
