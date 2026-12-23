<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends\Tests\Unit;

use Apermo\FoodWithFriends\InvalidInput;
use Apermo\FoodWithFriends\ItemData;
use Apermo\FoodWithFriends\ItemImport;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for reading AI-generated item lists.
 */
class ItemImportTest extends TestCase {

	private const JSON = '{"items":[{"name":"Raclette cheese","category":"Cheese","amount":800,"unit":"g"},{"name":"Onions"}]}';

	/**
	 * Provides input that cannot be imported and a part of the expected message.
	 *
	 * @return iterable<string, array{string, string}>
	 */
	public static function provide_invalid_input(): iterable {
		yield 'empty' => [ '', 'JSON' ];
		yield 'no JSON' => [ 'Here is your list: cheese, onions', 'JSON' ];
		yield 'cut off' => [ '{"items":[{"name":"Cheese"},{"na', 'JSON' ];
		yield 'no items' => [ '{"items":[]}', 'no items' ];
		yield 'grouped by category' => [ '{"Cheese":[{"name":"Gouda"}],"Sides":[{"name":"Onions"}]}', 'no items' ];
		yield 'grouped in items' => [ '{"items":{"Cheese":[{"name":"Gouda"}],"Sides":[{"name":"Onions"}]}}', 'no items' ];
		yield 'groups with trailing comma' => [ '{"Cheese":[{"name":"Gouda"}],"Sides":[{"name":"Onions"}],}', 'No valid JSON' ];
		yield 'groups cut off' => [ '{"Cheese":[{"name":"Gouda"}],"Sides":[{"na', 'No valid JSON' ];
		yield 'trailing comma' => [ '{"items":[{"name":"Cheese"},]}', 'No valid JSON' ];
		yield 'cut off list' => [ '[{"name":"Cheese"},{"na', 'No valid JSON' ];
		yield 'thousands separator' => [ '[{"name":"Cheese","amount":"1.000"}]', 'Entry 1 (Cheese):' ];
		yield 'items is a text' => [ '{"items":"Cheese"}', 'no items' ];
		yield 'entry without name' => [ '{"items":[{"name":"Cheese"},{"amount":2}]}', 'Entry 2:' ];
		yield 'entry with bad amount' => [ '{"items":[{"name":"Cheese","amount":"some"}]}', 'Entry 1 (Cheese):' ];
		yield 'entry is a text' => [ '{"items":["Cheese"]}', 'Entry 1:' ];
		yield 'too many' => [ '[' . \implode( ',', \array_fill( 0, 201, '{"name":"A"}' ) ) . ']', '200' ];
	}

	/**
	 * Sets up Brain Monkey.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubs(
			[
				'__',
				'sanitize_text_field',
			],
		);
	}

	/**
	 * Tears down Brain Monkey.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Verifies a valid list is read.
	 *
	 * @return void
	 */
	public function test_reads_valid_json(): void {
		$this->assertEquals( $this->expected(), ItemImport::parse( self::JSON ) );
	}

	/**
	 * Verifies the text an AI puts around the JSON is ignored.
	 *
	 * @return void
	 */
	public function test_ignores_surrounding_text(): void {
		$this->assertEquals( $this->expected(), ItemImport::parse( "```json\n" . self::JSON . "\n```" ) );
		$this->assertEquals( $this->expected(), ItemImport::parse( "Sure!\n\n```\n" . self::JSON . "\n```\nEnjoy [the] {meal}!" ) );
		$this->assertEquals( $this->expected(), ItemImport::parse( "\u{FEFF}" . self::JSON ) );
		$this->assertEquals( $this->expected(), ItemImport::parse( "List [for 4] {people}:\n" . self::JSON . "\nReplace {x} as needed [1]." ) );
	}

	/**
	 * Verifies brackets and quotes within a name do not end the JSON.
	 *
	 * @return void
	 */
	public function test_brackets_in_names_are_read(): void {
		$this->assertEquals(
			[ new ItemData( 'Cheese }] "old" \\', '', null, '' ) ],
			ItemImport::parse( 'List: [{"name":"Cheese }] \"old\" \\\\"}]' ),
		);
	}

	/**
	 * Verifies a list without the surrounding object is accepted.
	 *
	 * @return void
	 */
	public function test_accepts_plain_list(): void {
		$this->assertEquals( [ new ItemData( 'Onions', '', null, '' ) ], ItemImport::parse( '[{"name":"Onions"}]' ) );
	}

	/**
	 * Verifies unusable input is explained.
	 *
	 * @param string $input   Pasted text.
	 * @param string $message Part of the expected message.
	 *
	 * @return void
	 */
	#[DataProvider( 'provide_invalid_input' )]
	public function test_explains_invalid_input( string $input, string $message ): void {
		$this->expectException( InvalidInput::class );
		$this->expectExceptionMessage( $message );
		ItemImport::parse( $input );
	}

	/**
	 * Verifies existing and repeated names are flagged regardless of case and spacing.
	 *
	 * @return void
	 */
	public function test_flags_duplicates(): void {
		$items = [
			new ItemData( 'raclette  CHEESE', '', null, '' ),
			new ItemData( 'Äpfel', '', null, '' ),
			new ItemData( 'äpfel', '', null, '' ),
		];

		$this->assertSame( [ true, false, true ], ItemImport::find_duplicates( $items, [ 'Raclette Cheese' ] ) );
	}

	/**
	 * Returns the items of the test list.
	 *
	 * @return array<int, ItemData>
	 */
	private function expected(): array {
		return [
			new ItemData( 'Raclette cheese', 'Cheese', 800.0, 'g' ),
			new ItemData( 'Onions', '', null, '' ),
		];
	}
}
