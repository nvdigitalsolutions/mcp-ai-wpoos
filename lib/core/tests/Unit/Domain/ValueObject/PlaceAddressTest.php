<?php

/**
 * Tests for the PlaceAddress value object.
 *
 * The formatted line is derived; the parts are what structured data reads. The
 * cases cover a source that stores blank strings, a two-letter country code and
 * a country spelled out.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\ValueObject;

use Nvoos\Core\Domain\ValueObject\PlaceAddress;
use PHPUnit\Framework\TestCase;

final class PlaceAddressTest extends TestCase
{
    public function test_it_formats_only_the_parts_it_has(): void
    {
        $address = new PlaceAddress('West End Road', 'Negril', null, null, 'JM');

        $this->assertSame('West End Road, Negril, JM', $address->formatted());
    }

    public function test_an_empty_address_is_empty(): void
    {
        $this->assertTrue((new PlaceAddress())->isEmpty());
        $this->assertTrue((new PlaceAddress('', ' ', null))->isEmpty());
        $this->assertFalse((new PlaceAddress(null, 'Negril'))->isEmpty());
    }

    public function test_from_array_trims_and_nulls_blanks(): void
    {
        $address = PlaceAddress::fromArray(
            array(
                'streetAddress'  => '  West End Road ',
                'addressLocality' => ' Negril ',
                'addressRegion'  => '',
                'postalCode'     => ' NG1 ',
                'addressCountry' => 'jm',
            )
        );

        $this->assertSame('West End Road', $address->street);
        $this->assertSame('Negril', $address->city);
        $this->assertNull($address->state);
        $this->assertSame('NG1', $address->postalCode);
        $this->assertSame('JM', $address->country);
    }

    public function test_a_country_spelled_out_is_kept(): void
    {
        $address = PlaceAddress::fromArray(array('country' => 'Jamaica'));

        $this->assertSame('Jamaica', $address->country);
    }

    public function test_it_serialises_its_parts(): void
    {
        $address = new PlaceAddress('A', 'B', 'C', 'D', 'JM');

        $this->assertSame(
            array(
                'street'     => 'A',
                'city'       => 'B',
                'state'      => 'C',
                'postalCode' => 'D',
                'country'    => 'JM',
            ),
            $address->jsonSerialize()
        );
    }
}
