<?php
require_once dirname(__DIR__) . "/lib/ImageEditorDocument.php";

use image_editor\ImageEditorDocument;

function check($condition, $message)
{
    if (!$condition) throw new RuntimeException($message);
}

function expectInvalid($document, $project, $messagePart)
{
    try {
        ImageEditorDocument::normalize($document, $project);
    } catch (InvalidArgumentException $error) {
        check(stripos($error->getMessage(), $messagePart) !== false, "Unexpected validation error: " . $error->getMessage());
        return;
    }
    throw new RuntimeException("Expected document validation to fail.");
}

$project = (object) array("width_px" => 1280, "height_px" => 720);
$document = (object) array(
    "documentVersion" => 1,
    "pages" => array((object) array(
        "pageUuid" => "page-0001",
        "width" => 1280,
        "height" => 720,
        "background" => (object) array("type" => "solid", "color" => "#FFFFFF"),
        "elements" => array((object) array(
            "elementUuid" => "text-0001",
            "type" => "text",
            "name" => "Heading",
            "zIndex" => 99,
            "locked" => false,
            "hidden" => false,
            "properties" => (object) array("text" => "<b>Hello</b>", "fontId" => 7, "fontFamily" => "Example")
        ))
    ))
);

$normalized = ImageEditorDocument::normalize($document, $project);
check($normalized->pages[0]->background->color === "#ffffff", "Color was not normalized.");
check($normalized->pages[0]->elements[0]->zIndex === 0, "Layer order must be canonical.");
check($normalized->pages[0]->elements[0]->properties->text === "Hello", "Markup must be removed from text.");
check(ImageEditorDocument::fontIds($normalized) === array(7), "Font references were not collected.");
check(strlen(ImageEditorDocument::checksum($normalized)) === 64, "Checksum must be SHA-256.");

$transparent = json_decode(json_encode($document));
$transparent->pages[0]->background->color = "#7C3AED00";
$transparentNormalized = ImageEditorDocument::normalize($transparent, $project);
check($transparentNormalized->pages[0]->background->color === "#7c3aed00", "Transparent background must survive normalization.");
check(ImageEditorDocument::normalize(json_decode(json_encode($transparentNormalized)), $project)->pages[0]->background->color === "#7c3aed00", "Transparent background must survive a save/reload round trip.");

$multiPage = json_decode(json_encode($document));
$multiPage->pages[] = (object) array(
    "pageUuid" => "page-0002",
    "width" => 1280,
    "height" => 720,
    "background" => (object) array("type" => "solid", "color" => "#112233"),
    "elements" => array(
        (object) array(
            "elementUuid" => "text-0002",
            "type" => "text",
            "name" => "Caption",
            "properties" => (object) array("text" => "Second page", "fontId" => 9)
        ),
        (object) array(
            "elementUuid" => "image-0001",
            "type" => "image",
            "name" => "Photo",
            "properties" => (object) array(
                "assetId" => 42,
                "mediaReference" => "components/dock/soss-uploader/service/get/image_editor_asset/photo.png"
            )
        )
    )
);
$normalizedMultiPage = ImageEditorDocument::normalize($multiPage, $project);
check(count($normalizedMultiPage->pages) === 2, "Multiple pages were not retained.");
check(ImageEditorDocument::fontIds($normalizedMultiPage) === array(7, 9), "Font references were not collected across pages.");
check(ImageEditorDocument::assetIds($normalizedMultiPage) === array(42), "Asset references were not collected across pages.");

$duplicatePage = json_decode(json_encode($multiPage));
$duplicatePage->pages[1]->pageUuid = "page-0001";
expectInvalid($duplicatePage, $project, "Page identifiers");

$duplicateElement = json_decode(json_encode($multiPage));
$duplicateElement->pages[1]->elements[0]->elementUuid = "text-0001";
expectInvalid($duplicateElement, $project, "across pages");

$tooManyPages = json_decode(json_encode($document));
for ($pageNumber = 2; $pageNumber <= ImageEditorDocument::MAX_PAGES + 1; $pageNumber++) {
    $page = json_decode(json_encode($document->pages[0]));
    $page->pageUuid = "page-" . str_pad(strval($pageNumber), 4, "0", STR_PAD_LEFT);
    $page->elements = array();
    $tooManyPages->pages[] = $page;
}
expectInvalid($tooManyPages, $project, "between 1 and");

$wrongSize = json_decode(json_encode($document));
$wrongSize->pages[0]->width = 100;
expectInvalid($wrongSize, $project, "dimensions");

$unknownProperty = json_decode(json_encode($document));
$unknownProperty->pages[0]->elements[0]->properties->script = "alert(1)";
expectInvalid($unknownProperty, $project, "Unsupported property");

$unsafe = json_decode('{"documentVersion":1,"pages":[{"pageUuid":"page-0001","width":1280,"height":720,"background":{"type":"solid","color":"#ffffff"},"elements":[],"constructor":{"polluted":true}}]}');
expectInvalid($unsafe, $project, "Unsafe document key");

echo "ImageEditorDocument rules: OK\n";
?>
