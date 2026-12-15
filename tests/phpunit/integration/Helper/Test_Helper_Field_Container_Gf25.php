<?php

declare( strict_types=1 );

namespace GFPDF\Helper;

use GFPDF\Tests\Integration\TestCase;

/**
 * @package     Gravity PDF
 * @copyright   Copyright (c) 2026, Blue Liquid Designs
 * @license     http://opensource.org/licenses/gpl-2.0.php GNU Public License
 */

/**
 * @group   helper
 */
class Test_Helper_Field_Container_Gf25 extends TestCase {
	/**
	 * @var Helper_Field_Container_Gf25
	 */
	protected $class;

	public function set_up(): void {
		parent::set_up();

		$this->class = new Helper_Field_Container_Gf25();
	}

	/**
	 * Verify running a big chunk of HTML through QueryPath doesn't break our markup in unexpected days
	 * @dataProvider provider_close
	 */
	public function test_close( $html, ?string $expected = null ): void {
		$expected = $expected ?? $html;

		ob_start();
		$this->class->generate(new \GF_Field());
		echo $html;
		$this->class->close();

		$test_html = ob_get_clean();
		$minify_html = $this->minify( $test_html );
		$this->assertEqualHTML( "<div class=\"row-separator odd\">$expected</div>", $minify_html );
	}

	public function provider_close(): array {
		return [
			[ '<div class="row-separator odd"><div id="field-3" class="gfpdf-field gfpdf-textarea  grid grid-4"><div class="inner-container"><div class="label"><strong>Rich Text</strong></div><div class="value"><p>This is my content</p><p><strong>It is now bold </strong> but I might add some <em>italics.</em></p><ul><li>This is a list</li><li>Item 2</li><li>Another item</li></ul><p>But maybe I want an ordered list instead...</p><ol><li>This is my ordered list</li><li>I need another one</li></ol><p>Sometimes I find the need for a good quote:</p><blockquote><p>To be, or not to be. That is the question, my friend.</p></blockquote></div></div></div><div id="field-1" class="gfpdf-field gfpdf-signature  grid grid-4"><div class="inner-container"><div class="label"><strong>Signature</strong></div><div class="value"><img src="/Users/jakejackson/Sites/gravitypdf/wp-content/uploads/gravity_forms/signatures/62e8a8ae896dc1.16979298.png" alt="Signature" width="100" /></div></div></div><div id="field-4" class="gfpdf-field gfpdf-html  grid grid-4"><div class="inner-container" style="width: 100%"><div class="value"><img src="clouds.jpg" align="BOTTOM" /><hr /><a href="http://somegreatsite.com">Link Name</a> is a link to another nifty site<h1>This is a Header</h1><h2>This is a Medium Header</h2>Send me mail at <a href="mailto:support@yourcompany.com">support@yourcompany.com</a>.<p> This is a new paragraph!</p><b>This is a new paragraph!</b><br /><b><i>This is a new sentence without a paragraph break, in bold italics.</i></b><hr /></div></div></div></div>' ],
			[ '<pagebreak />' ],
			[ '<tocpagebreak links="on" />' ],
			[ '<div class="row-separator"><div class="grid"><div class="inner-container">First</div></div><div class="grid"><div class="inner-container" style="width: 100%"><tocpagebreak links="on" /></div></div></div>' ],
			[ '<div class="grid"><div class="inner-container" style="width: 100%"><a href="?a=1&amp;b=%5Bx%5D">&#091;gravitypdf id=&quot;1&quot;&#093; &#123;all_fields&#125; &amp;#091; &nbsp;&lt;b&gt;</a></div></div>',
				/* An escaped tag stays inert */
				"<div class=\"grid\"><div class=\"inner-container\" style=\"width: 100%\"><a href=\"?a=1&amp;b=%5Bx%5D\">[\u{FEFF}gravitypdf id=&quot;1&quot;&#093; {\u{FEFF}all_fields&#125; &amp;#091; &nbsp;&lt;b&gt;</a></div></div>",
			],
		];
	}

	/**
	 * @testWith [true]
	 *           [false]
	 */
	public function test_close_keeps_empty_elements_closed( bool $legacy ): void {
		add_filter( 'wp_kses_force_legacy_parser', $legacy ? '__return_true' : '__return_false' );

		ob_start();
		$this->class->generate( new \GF_Field() );
		echo '<div class="gfpdf-section-title"><h3></h3></div><p></p><span class="icon"></span><meter value="1"></meter>';
		$this->class->close();

		$this->assertStringContainsString(
			'<div class="gfpdf-section-title"><h3></h3></div><p></p><span class="icon"></span><meter value="1"></meter>',
			$this->minify( ob_get_clean() )
		);
	}

	protected function minify($html) {
		$html = preg_replace(
			[ '/\n/', '/\t/', '/\>\s+\</' ],
			[ '', '', '><' ],
			$html
		);

		return $html;
	}

	public function test_css_grid_insertion() {
		$field = new \GF_Field();
		$field->cssClass = '';
		$field->layoutGridColumnSpan = 6;

		$this->class->generate( $field );

		$this->assertStringContainsString('grid grid-6', $field->cssClass );

		$this->class->generate( $field );
		$this->assertStringContainsString('grid grid-6', $field->cssClass );

		ob_end_clean();
	}

	public function test_spacer_ends_the_row() {
		$form_id = $this->gf_factory()->form->create(
			[],
			[
				'title'         => 'Spacer',
				'markupVersion' => 2,
				'fields'        => [
					[ 'id' => 1, 'type' => 'text', 'layoutGroupId' => 'a', 'layoutGridColumnSpan' => 4, 'layoutSpacerGridColumnSpan' => 8 ],
					[ 'id' => 2, 'type' => 'text', 'layoutGroupId' => 'b', 'layoutGridColumnSpan' => 4 ],
				],
			]
		);

		ob_start();
		foreach ( \GFAPI::get_form( $form_id )['fields'] as $field ) {
			$this->class->generate( $field );
		}
		$this->class->close();

		$this->assertSame( 2, substr_count( ob_get_clean(), 'row-separator' ) );
	}
}
