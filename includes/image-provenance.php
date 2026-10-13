<?php
/**
 * Marks AI-generated images as such inside the file, using the IPTC Digital Source Type
 * "trainedAlgorithmicMedia" in an XMP packet. Google recommends this for AI images in Search and
 * requires it in Merchant Center; it is also the field C2PA and the EU code of practice build on.
 *
 * Supports JPEG and PNG (what the image providers return). Other formats are left unchanged.
 * Resized copies that WordPress makes may drop the metadata; the original upload keeps it.
 *
 * @package CodrvaInkflow
 */

if (!defined('ABSPATH')) {
    exit;
}

class CodrvaInkflow_ImageProvenance {

    const DIGITAL_SOURCE_TYPE = 'http://cv.iptc.org/newscodes/digitalsourcetype/trainedAlgorithmicMedia';

    public static function xmpPacket() {
        return '<?xpacket begin="' . "\xEF\xBB\xBF" . '" id="W5M0MpCehiHzreSzNTczkc9d"?>'
            . '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
            . '<rdf:Description rdf:about="" xmlns:Iptc4xmpExt="http://iptc.org/std/Iptc4xmpExt/2008-02-29/"'
            . ' Iptc4xmpExt:DigitalSourceType="' . self::DIGITAL_SOURCE_TYPE . '"/>'
            . '</rdf:RDF></x:xmpmeta><?xpacket end="w"?>';
    }

    /** Add the AI marker to an image file in place. Returns true when the file was marked. */
    public static function markAiGenerated($path) {
        if (!is_string($path) || !is_file($path) || !is_writable($path)) {
            return false;
        }
        $data = file_get_contents($path); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local temp file
        if ($data === false || strlen($data) < 16) {
            return false;
        }
        if (strpos($data, 'trainedAlgorithmicMedia') !== false) {
            return true; // already marked (some providers add it themselves)
        }
        if (substr($data, 0, 2) === "\xFF\xD8") {
            $marked = self::markJpeg($data);
        } elseif (substr($data, 0, 8) === "\x89PNG\r\n\x1a\n") {
            $marked = self::markPng($data);
        } else {
            return false;
        }
        if ($marked === null) {
            return false;
        }
        return file_put_contents($path, $marked) !== false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_put_contents_file_put_contents -- local temp file
    }

    /** JPEG: APP1 segment with the XMP namespace header, placed after SOI and any APP0 (JFIF). */
    private static function markJpeg($data) {
        if (strpos($data, "http://ns.adobe.com/xap/1.0/\0") !== false) {
            return null; // has XMP already; do not write a second packet
        }
        $payload = "http://ns.adobe.com/xap/1.0/\0" . self::xmpPacket();
        if (strlen($payload) + 2 > 65535) {
            return null;
        }
        $segment = "\xFF\xE1" . pack('n', strlen($payload) + 2) . $payload;
        $offset = 2;
        if (substr($data, 2, 2) === "\xFF\xE0") {
            $len = unpack('n', substr($data, 4, 2))[1];
            $offset = 4 + $len;
        }
        return substr($data, 0, $offset) . $segment . substr($data, $offset);
    }

    /** PNG: iTXt chunk "XML:com.adobe.xmp" placed right after IHDR. */
    private static function markPng($data) {
        if (substr($data, 12, 4) !== 'IHDR') {
            return null;
        }
        $type = 'iTXt';
        $body = "XML:com.adobe.xmp\0" . "\0\0" . "\0" . "\0" . self::xmpPacket();
        $chunk = pack('N', strlen($body)) . $type . $body . pack('N', crc32($type . $body));
        $ihdrEnd = 8 + 4 + 4 + 13 + 4;
        return substr($data, 0, $ihdrEnd) . $chunk . substr($data, $ihdrEnd);
    }
}
