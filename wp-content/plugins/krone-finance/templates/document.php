<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

// All coordinates in mm. Variable text is plain text, never executable TCPDF HTML.
$ink = array( 36, 44, 49 );
$muted = array( 83, 92, 96 );
$gold = array( 143, 104, 35 );
$cream = array( 249, 246, 237 );
$money = static function ( int $value ): string {
	$whole = preg_replace( '/\B(?=(\d{3})+(?!\d))/', '.', (string) intdiv( abs( $value ), 100 ) );
	return ( $value < 0 ? '-' : '' ) . $whole . ',' . sprintf( '%02d', abs( $value ) % 100 ) . ' €';
};
$percent = static fn( int $rate ) => rtrim( rtrim( sprintf( '%d,%03d', intdiv( $rate, 1000 ), $rate % 1000 ), '0' ), ',' ) . ' %';
$cell = static function ( $x, $y, $width, $text, $size = 10, $style = '', $align = 'L', $color = null ) use ( $pdf, $ink ) {
	$pdf->SetTextColorArray( $color ?? $ink );
	$pdf->SetFont( 'helvetica', $style, $size );
	$pdf->SetXY( $x, $y );
	$pdf->Cell( $width, 5, $text, 0, 0, $align, false, '', 1 );
};
$rule = static function ( $y ) use ( $pdf ) {
	$pdf->Line( 18, $y, 192, $y, array( 'width' => 0.2, 'color' => array( 214, 208, 192 ) ) );
};
$page = static function () use ( $pdf, $resources, $cell, $rule, $data, $gold, $cream, $title, $draft ) {
	$pdf->AddPage();
	if ( $resources['logo'] ) {
		$pdf->Image( $resources['logo'], 18, 12, 42, 20, '', '', '', false, 300, '', false, false, 0, 'LM' );
	}
	if ( $draft ) {
		$pdf->Rect( 134, 15, 58, 9, 'F', array(), $cream );
		$cell( 134, 17, 58, 'ENTWURF  /  MUSTER', 9, 'B', 'C', $gold );
	}
	if ( isset( $data['booking_reference'] ) ) {
		$cell( 84, 18, 108, $data['booking_reference'], 9, '', 'R' );
	}
	$cell( 84, 26, 108, $data['reference'], 10, 'B', 'R' );
	$rule( 36 );
	$pdf->SetFont( 'times', '', 24 );
	$pdf->SetTextColor( 36, 44, 49 );
	$pdf->SetXY( 18, 40 );
	$pdf->Cell( 124, 11, $title );
	$cell( 143, 44, 49, $data['date'], 10, '', 'R' );
	return 56;
};
$y = $page();
$cell( 18, $y, 85, $is_fee ? 'BELEGEMPFÄNGER' : 'RECHNUNGSEMPFÄNGER', 8, 'B', 'L', $gold );
$cell( 111, $y, 81, 'BEZUG', 8, 'B', 'L', $gold );
$pdf->SetFont( 'helvetica', '', 10 );
$pdf->SetTextColorArray( $ink );
$pdf->MultiCell( 84, 5, $data['recipient'], 0, 'L', false, 1, 18, $y + 7 );
$bottom = $pdf->GetY();
$y += 7;
$refs = array();
if ( ! empty( $data['original'] ) && ! empty( $data['original_date'] ) ) {
	$refs = array( 'Rechnung' => $data['original'], 'Vom' => $data['original_date'] );
}
$refs += isset( $data['periods'] ) ? DocumentPdf::stay_labels( $data['periods'] ) : array( 'Aufenthalt' => $data['stay'] );
if ( ! empty( $data['previous'] ) ) {
	$refs[ $is_fee ? 'Stornorechnung' : 'Vorbeleg' ] = $data['previous'];
}
foreach ( $refs as $label => $value ) {
	$cell( 111, $y, 24, $label, 9, '', 'L', $muted );
	$cell( 135, $y, 57, $value, 9, 'B', 'R' );
	$y += 5.5;
}
$y = max( $bottom, $y ) + 7;
if ( $y > 225 ) {
	throw new \DomainException( 'Empfängeranschrift zu lang für das Seitenlayout.' );
}
$cell( 18, $y, 174, 'GRUND', 8, 'B', 'L', $gold );
$pdf->SetFont( 'helvetica', '', 10 );
$pdf->SetTextColorArray( $ink );
$pdf->MultiCell( 174, 5, $data['reason'], 0, 'L', false, 1, 18, $y + 6 );
$y = $pdf->GetY() + 8;
if ( $y > 266 ) {
	throw new \DomainException( 'Begründung zu lang für das Seitenlayout.' );
}
if ( $is_fee ) :
	// A channel reported fee has no room position; it is shown as a single reported amount.
	$channel_layout = 'channel' === ( $data['fee_layout'] ?? '' );
	$first = true;
	foreach ( $lines as $item ) {
		if ( $y + ( $first ? 21 : 11 ) > 268 ) {
			$y = $page();
			$first = true;
		}
		if ( $first ) {
			$pdf->Rect( 18, $y, 174, 10, 'F', array(), $ink );
			if ( $channel_layout ) {
				$cell( 21, $y + 2.5, 115, 'KANALMELDUNG', 9, 'B', 'L', array( 255, 255, 255 ) );
				$cell( 136, $y + 2.5, 53, 'Betrag', 9, 'B', 'R', array( 255, 255, 255 ) );
			} else {
				foreach ( array( 'Zimmer', 'Erste Nacht', 'Abzug Frühstück', 'Grundlage', 'Gebühr' ) as $i => $label ) {
					$cell( 21 + 34 * $i, $y + 2.5, 32, $label, 9, 'B', $i ? 'R' : 'L', array( 255, 255, 255 ) );
				}
			}
			$first = false;
			$y += 10;
		}
		if ( $channel_layout ) {
			$cell( 21, $y + 3, 115, (string) $item['label'], 9 );
			$cell( 136, $y + 3, 53, $money( $item['fee'] ), 9, 'B', 'R' );
		} else {
			$cell( 21, $y + 3, 32, (string) $item['room'], 9 );
			foreach ( array( 'night', 'breakfast', 'base', 'fee' ) as $i => $key ) {
				$cell( 55 + 34 * $i, $y + 3, 32, $money( 'breakfast' === $key ? -$item[ $key ] : $item[ $key ] ), 9, 'fee' === $key ? 'B' : '', 'R' );
			}
		}
		$y += 11;
		$rule( $y );
	}
	if ( $y + 76 > 268 ) {
		$y = $page();
	}
	$cell( 21, $y + 3, 115, 'Gesamtbetrag', 11, 'B' );
	$cell( 136, $y + 3, 53, $money( $data['fee'] ), 11, 'B', 'R' );
	$cell( 18, $y + 15, 174, 'Echter Schadensersatz. Der Betrag ist nicht umsatzsteuerbar. Es wird keine Umsatzsteuer ausgewiesen.', 9, '', 'L', $muted );
	$cell( 18, $y + 29, 174, 'ZAHLUNGSÜBERSICHT', 8, 'B', 'L', $gold );
	$cell( 18, $y + 37, 115, 'Bereits geleistete Zahlung' );
	$cell( 136, $y + 37, 53, $money( $data['paid'] ), 10, '', 'R' );
	$cell( 18, $y + 45, 115, 'Abzüglich Gebühr' );
	$cell( 136, $y + 45, 53, $money( -$data['fee'] ), 10, '', 'R' );
	$balance = $data['paid'] - $data['fee'];
	$pdf->Rect( 18, $y + 55, 174, 13, 'F', array(), $cream );
	$cell( 21, $y + 59, 115, $balance < 0 ? 'Offener Betrag' : 'Erstattungsbetrag', 11, 'B' );
	$cell( 136, $y + 59, 53, $money( abs( $balance ) ), 12, 'B', 'R' );
else :
$columns = static function ( $y, $values, $style = '', $color = null ) use ( $cell ) {
	foreach ( array( 100, 121, 145, 169 ) as $index => $x ) {
		$cell( $x, $y, $index ? 20 : 16, $values[ $index ], 9, $style, 'R', $color );
	}
};
$heading = static function ( $y ) use ( $cell, $columns, $pdf, $ink ) {
	$pdf->Rect( 18, $y, 174, 10, 'F', array(), $ink );
	$white = array( 255, 255, 255 );
	$cell( 21, $y + 2.5, 76, 'Leistung', 9, 'B', 'L', $white );
	$columns( $y + 2.5, array( 'USt.', 'Netto', 'Steuer', 'Brutto' ), 'B', $white );
	return $y + 10;
};
$first = true;
foreach ( $lines as $item ) {
	$label = 'Zimmer ' . $item['room'] . ' · ' . $item['label'];
	$pdf->SetFont( 'helvetica', '', 9 );
	$height = max( 10, $pdf->getStringHeight( 76, $label ) + 6 );
	if ( $height > 201 ) {
		throw new \DomainException( 'Leistungsbeschreibung zu lang für eine Seite.' );
	}
	if ( $y + $height + ( $first ? 10 : 0 ) > 268 ) {
		$y = $page();
		$first = true;
	}
	if ( $first ) {
		$y = $heading( $y );
		$first = false;
	}
	$pdf->SetFont( 'helvetica', '', 9 );
	$pdf->SetTextColorArray( $ink );
	$pdf->MultiCell( 76, 5, $label, 0, 'L', false, 1, 21, $y + 2.5 );
	$columns( $y + 2.5, array( $percent( $item['rate'] ), $money( $item['net'] ), $money( $item['tax'] ), $money( $item['gross'] ) ) );
	$y += $height;
	$rule( $y );
}
if ( $y + 11 > 268 ) {
	$y = $page();
}
$pdf->Rect( 18, $y, 174, 11, 'F', array(), $cream );
$cell( 21, $y + 3, 70, 'Gesamt', 10, 'B' );
$columns( $y + 3, array( '', $money( $sum['net'] ), $money( $sum['tax'] ), $money( $sum['gross'] ) ), 'B' );
$y += 20;
if ( $y + 61 + count( $groups ) * 7 > 268 ) {
	$y = $page();
}
$cell( 18, $y, 174, 'UMSATZSTEUERÜBERSICHT', 8, 'B', 'L', $gold );
$y += 7;
foreach ( $groups as $rate => $group ) {
	if ( $y + 7 > 268 ) {
		$y = $page();
	}
	$cell( 18, $y, 80, 'Umsatzsteuer ' . $percent( $rate ), 9 );
	$columns( $y, array( '', $money( $group['net'] ), $money( $group['tax'] ), $money( $group['gross'] ) ) );
	$y += 7;
}
$rule( $y );
$y += 8;
$summary = array( 'Ursprünglicher Rechnungsbetrag' => $data['original_gross'] );
if ( $data['before'] !== $data['original_gross'] ) {
	$summary['Rechnungswert vor diesem Beleg'] = $data['before'];
}
$summary[ 'replacement' === $type ? 'Ersatzrechnung' : ( 'cancellation' === $type ? 'Stornobetrag' : 'Korrekturbetrag' ) ] = $sum['gross'];
if ( $y + 8 * count( $summary ) + 16 > 268 ) {
	$y = $page();
}
foreach ( $summary as $label => $value ) {
	$cell( 18, $y, 120, $label );
	$cell( 138, $y, 51, $money( $value ), 10, '', 'R' );
	$y += 8;
}
$pdf->Rect( 18, $y, 174, 13, 'F', array(), $cream );
$cell( 21, $y + 4, 115, 'replacement' === $type ? 'Neuer Rechnungswert' : 'Verbleibender Rechnungswert', 11, 'B' );
$cell( 136, $y + 4, 53, $money( $remaining ), 12, 'B', 'R' );
endif;
$count = $pdf->getNumPages();
for ( $i = 1; $i <= $count; ++$i ) {
	$pdf->setPage( $i );
	$has_issuer = '' !== $resources['issuer'];
	$rule( $has_issuer ? 270 : 273 );
	$cell( 18, $has_issuer ? 271 : 276, 174, preg_replace( '/\s+/u', ' ', $resources['company'] ), 9, 'B' );
	if ( $has_issuer ) {
		$cell( 18, 277, 174, $resources['issuer'], 8 );
	}
	if ( $draft ) {
		$cell( 18, 283, 135, 'Entwurf zur Prüfung · Kein gültiger Rechnungsbeleg', 8, '', 'L', $muted );
	}
	$cell( 153, 283, 39, "Seite $i / $count", 8, '', 'R', $muted );
}
