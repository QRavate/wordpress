<?php
use PHPUnit\Framework\TestCase;
use QRavate\Gtin;

final class GtinTest extends TestCase {
	public function test_accepts_every_gtin_length_and_pads_to_14() {
		$this->assertSame( '03760123456784', Gtin::normalize( '3760123456784' ) );
		$this->assertSame( '04006381333931', Gtin::normalize( '4006381333931' ) );
		$this->assertSame( '00000096385074', Gtin::normalize( '96385074' ) );       // GTIN-8.
		$this->assertSame( '00036000291452', Gtin::normalize( '036000291452' ) );   // UPC-A.
		$this->assertSame( '10614141000415', Gtin::normalize( '10614141000415' ) ); // GTIN-14.
	}

	public function test_tolerates_spaces_dots_and_hyphens() {
		$this->assertSame( '03760123456784', Gtin::normalize( ' 3 760123-456784 ' ) );
	}

	public function test_refuses_a_wrong_check_digit_length_or_text() {
		$this->assertNull( Gtin::normalize( '3760123456785' ) );
		$this->assertNull( Gtin::normalize( '12345' ) );
		$this->assertNull( Gtin::normalize( '978-2-07-036024-5X' ) );
		$this->assertNull( Gtin::normalize( '' ) );
		$this->assertNull( Gtin::normalize( array( '3760123456784' ) ) );
	}
}
