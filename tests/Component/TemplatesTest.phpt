<?php declare(strict_types=1);

/**
 * Test: bundled Latte widgets
 */

use Latte\Engine;
use Latte\Loaders\StringLoader;
use Nette\Bridges\ApplicationLatte\UIExtension;
use Tester\Assert;
use Tester\DomQuery;

require __DIR__ . '/../bootstrap.php';


/** The control of a presenter for n:href of the dropdown: links are "/<destination>". */
final class ControlStub
{
	/** @param array<mixed> $args */
	public function link(string $destination, array $args = []): string
	{
		return '/' . $destination;
	}
}


/** Latte with the widgets of the package by their file names and texts as [text]. */
function createLatte(string $page): Engine
{
	$templates = ['page' => $page];
	foreach (glob(__DIR__ . '/../../src/assets/latte/*.latte') as $file) {
		$templates[basename($file)] = file_get_contents($file);
	}

	$latte = new Engine;
	$latte->setLoader(new StringLoader($templates));
	$latte->setStrictParsing();
	$latte->addExtension(new UIExtension(null));
	$latte->addExtension(new Latte\Essential\TranslatorExtension(fn(mixed $message): string => '[' . $message . ']'));
	$latte->addProvider('uiControl', new ControlStub);
	return $latte;
}


function render(string $page): DomQuery
{
	return DomQuery::fromHtml(createLatte($page)->renderToString('page'));
}


/**
 * The classes or ids of the children of the first element found, in their order.
 * @return list<string>
 */
function children(DomQuery $dom, string $selector): array
{
	$children = [];
	foreach ($dom->find($selector)[0]->children() as $child) {
		$children[] = (string) ($child['id'] ?? $child['class']);
	}

	return $children;
}


test('All bundled templates compile', function () {
	foreach (glob(__DIR__ . '/../../src/assets/latte/*.latte') as $file) {
		Assert::noError(fn() => createLatte('')->compile(basename($file)));
	}
});


test('A modal has its id, label, title and body, and no empty footer', function () {
	$dom = render('{embed "@modal.latte", id: edit}{block title}Edit{/block}<p n:block="body">Body</p>{/embed}');

	Assert::true($dom->has('div#edit.modal.fade[aria-labelledby=edit-label][data-bs-backdrop=static] > div[class=modal-dialog]'));
	Assert::same('Edit', trim((string) $dom->find('h1#edit-label.modal-title')[0]));
	Assert::true($dom->has('.modal-header .btn-close[data-bs-dismiss=modal][aria-label="[Close]"]'));
	Assert::same('Body', (string) $dom->find('.modal-body p')[0]);
	Assert::false($dom->has('.modal-footer'));
	Assert::false($dom->has('.modal-status'));
});


test('A confirmation is centered with the line and the icon of its theme', function () {
	$dom = render('{embed "@modal.latte", id: del, theme: danger, confirm: true}{block title}Delete?{/block}{block footer}<button>OK</button>{/block}{/embed}');

	Assert::true($dom->has('.modal-dialog.modal-dialog-centered.modal-confirm.theme-danger'));
	Assert::true($dom->has('.modal-status'));
	Assert::true($dom->has('.modal-body i.bi-exclamation-triangle.modal-confirm-icon'));
	Assert::same('Delete?', trim((string) $dom->find('h2#del-label')[0]));
	Assert::false($dom->has('.modal-header'));
	Assert::true($dom->has('.modal-footer button'));
});


test('A confirmation with an icon of its own', function () {
	$dom = render('{embed "@modal.latte", id: m, confirm: true, icon: "bi bi-trash"}{block title}T{/block}{/embed}');
	Assert::true($dom->has('i.bi-trash.modal-confirm-icon'));
});


test('An offcanvas has its id, width, header and body', function () {
	$dom = render('{embed "@offcanvas.latte", id: panel, size: "48rem"}{block title}Panel{/block}<div n:block="header" class="tabs">Tabs</div><p n:block="body">Body</p>{/embed}');

	Assert::true($dom->has('div#panel.offcanvas.offcanvas-end[aria-labelledby=panel-label][data-bs-backdrop=static]'));
	Assert::same('--bs-offcanvas-width: 48rem', (string) $dom->find('#panel')[0]['style']);
	Assert::same(['panel-label', 'tabs', 'btn-close'], children($dom, '.offcanvas-header'));
	Assert::same('Body', (string) $dom->find('.offcanvas-body p')[0]);
});


test('An offcanvas has the default width and no empty body', function () {
	$dom = render('{embed "@offcanvas.latte", id: f}{block title}F{/block}{/embed}');

	Assert::same('--bs-offcanvas-width: 61rem', (string) $dom->find('#f')[0]['style']);
	Assert::false($dom->has('.offcanvas-body'));
});


test('A dropdown has its button and items', function () {
	$dom = render('{embed "@dropdown.latte", name: Actions, icon: "bi bi-gear", align: end}
		{block menu}
			{include item, name: Edit, link: "edit"}
			{include divider}
			{include item, name: Delete, link: "delete!"}
		{/block}
	{/embed}');

	Assert::true($dom->has('div.dropdown > button.btn.btn-secondary.dropdown-toggle[data-bs-toggle=dropdown][aria-expanded=false]'));
	Assert::true($dom->has('button i.bi-gear'));
	Assert::contains('[Actions]', (string) $dom->find('button')[0]);
	Assert::true($dom->has('ul.dropdown-menu.dropdown-menu-end a.dropdown-item[href="/edit"]'));
	Assert::true($dom->has('hr.dropdown-divider'));
	Assert::same('[Delete]', (string) $dom->find('a[href="/delete!"]')[0]);
});


test('A dropdown without align and icon has only its own classes', function () {
	$dom = render('{embed "@dropdown.latte", name: Actions}{block menu}{include divider}{/block}{/embed}');
	Assert::true($dom->has('ul[class=dropdown-menu]'));
	Assert::false($dom->has('button i'));
});


test('Tabs are a segmented group with a pane per key', function () {
	$dom = render('{embed "@tabs.latte", id: product, tabs: [form: Product, variants: Variants]}
		<p n:block="form">Form</p>
		{block variants}List{/block}
	{/embed}');

	Assert::true($dom->has('div.btn-group.btn-group-segmented[role=tablist]'));
	Assert::true($dom->has('button#product-form-tab.btn.active[data-bs-toggle=pill][data-bs-target="#product-form"][aria-selected=true]'));
	Assert::same('[Variants]', trim((string) $dom->find('#product-variants-tab')[0]));
	Assert::true($dom->has('div#product-form.tab-pane.fade.show.active[aria-labelledby=product-form-tab] p'));
	Assert::true($dom->has('div#product-variants.tab-pane:not(.active)'));
});


test('Tabs have their active tab', function () {
	$dom = render('{embed "@tabs.latte", id: t, tabs: [a: A, b: B], active: b}{block a}a{/block}{block b}b{/block}{/embed}');
	Assert::true($dom->has('#t-b-tab.active[aria-selected=true]'));
	Assert::true($dom->has('#t-b.show.active'));
	Assert::false($dom->has('#t-a.active'));
});


test('The dismiss button closes the given element type, with Close or its label', function () {
	$dom = render('{import "@dismiss-button.latte"}{include dismiss-button, type: modal}');
	Assert::true($dom->has('button.btn.btn-secondary[data-bs-dismiss=modal]'));
	Assert::same('[Close]', trim((string) $dom->find('button')[0]));

	$dom = render('{import "@dismiss-button.latte"}{include dismiss-button, type: offcanvas, label: Cancel, class: "btn btn-link"}');
	Assert::true($dom->has('button.btn.btn-link[data-bs-dismiss=offcanvas]'));
	Assert::same('[Cancel]', trim((string) $dom->find('button')[0]));
});
