<?php
/**
 * Lays out an invoice on A4 pages. Pure: it takes the data and a money formatter and returns page
 * content, so it can be unit tested without WordPress.
 *
 * Page 1 has the full header and billing block. Long item lists continue on new pages with the table
 * header repeated. Each page has the accent band and the footer. The last page has the totals, the amount
 * in words, payment details (with a UPI QR), notes, terms and the signature block.
 */
if ( ! defined( 'ABSPATH' ) && ! defined( 'MORASDASH_TESTING' ) ) {
	exit;
}

require_once __DIR__ . '/class-pdf.php';
require_once __DIR__ . '/class-invoice-model.php';
require_once dirname( __DIR__ ) . '/payments/class-qr.php';

class MorasDash_Invoice_Layout {

	const L      = 50;   // left margin
	const R      = 545;  // right edge
	const BOTTOM = 150;  // table rows stop above this so the totals fit
	const TOP    = 760;  // first line below the header on continuation pages
	const GREY   = array( 0.8, 0.8, 0.8 );
	const MUTED  = array( 0.4, 0.4, 0.4 );
	const GREEN  = array( 0.082, 0.502, 0.239 );
	const WHITE  = array( 1, 1, 1 );
	const INK    = array( 0.1, 0.1, 0.1 );

	private $pages = array();
	private $page;
	private $y;
	private $tpl;
	private $accent;
	private $fmt;
	private $cur;
	private $inv_no   = '';
	private $show_hsn = false;

	/**
	 * @param array    $inv     invoice_no, customer_name, customer_email, customer_address, customer_state,
	 *                          created_at, due_date, paid_at, currency
	 * @param array    $items   [ description, qty, rate (minor), gst, hsn ]
	 * @param array    $totals  from MorasDash_Invoice_Model::totals()
	 * @param array    $tpl     company_name, company_address, gstin, bank_details, upi_vpa, show_upi_qr, terms,
	 *                          footer, accent, notes, signature_name, show_hsn, show_words
	 * @param callable $fmt     fn( int $minor, string $currency ): string
	 * @return string[] content for each page
	 */
	public static function pages( array $inv, array $items, array $totals, array $tpl, $fmt ) {
		$l = new self();
		return $l->run( $inv, $items, $totals, $tpl, $fmt );
	}

	private function run( $inv, $items, $totals, $tpl, $fmt ) {
		$this->tpl      = $tpl;
		$this->accent   = MorasDash_PDF::rgb( $tpl['accent'] ?? MorasDash_Invoice_Model::DEFAULT_ACCENT );
		$this->fmt      = $fmt;
		$this->cur      = $inv['currency'];
		$this->inv_no   = (string) $inv['invoice_no'];
		$this->show_hsn = ! empty( $tpl['show_hsn'] );

		$this->new_page( true, $inv );
		$this->billing_block( $inv );
		$this->export_block( $inv );
		$this->table_header();
		foreach ( $items as $i => $it ) {
			$this->item_row( $it, $totals['lines'][ $i ] );
		}
		$this->totals_block( $totals, $inv );
		$this->payment_and_terms( $inv, $totals );
		$this->signature_block();

		$this->pages[] = $this->page->ops();
		return $this->pages;
	}

	/** Starts a page: accent band and footer always, full header on the first page only. */
	private function new_page( $first, $inv = null ) {
		if ( $this->page ) {
			$this->pages[] = $this->page->ops();
		}
		$this->page = MorasDash_PDF::page();
		$p          = $this->page;
		$p->rect( 0, 818, MorasDash_PDF::PAGE_W, 24, $this->accent );

		$footer = trim( (string) ( $this->tpl['footer'] ?? '' ) );
		if ( $footer !== '' ) {
			$p->text( self::L, 30, 8, mb_substr( $footer, 0, 160 ), false, self::MUTED );
		}
		$p->text_right( self::R, 30, 8, 'Page ' . ( count( $this->pages ) + 1 ), false, self::MUTED );

		if ( $first ) {
			$p->text( self::L, 790, 18, (string) $this->tpl['company_name'], true, self::INK );
			$this->y = 774;
			foreach ( $this->lines( $this->tpl['company_address'] ?? '', 260, 9 ) as $ln ) {
				$p->text( self::L, $this->y, 9, $ln, false, self::MUTED );
				$this->y -= 11;
			}
			if ( ! empty( $this->tpl['gstin'] ) ) {
				$p->text( self::L, $this->y, 9, 'GSTIN: ' . $this->tpl['gstin'], false, self::MUTED );
				$this->y -= 11;
			} else {
				// An unregistered supplier cannot charge GST or issue a tax invoice.
				$p->text( self::L, $this->y, 9, 'Supplier not registered under GST', false, self::MUTED );
				$this->y -= 11;
			}

			$compo = ! empty( $this->tpl['composition'] );
			$title = $compo ? 'BILL OF SUPPLY' : ( ! empty( $this->tpl['gstin'] ) ? 'TAX INVOICE' : 'INVOICE' );
			$p->text_right( self::R, 790, 16, $title, true, $this->accent );
			if ( ! empty( $inv['cancelled_at'] ) ) {
				$p->text( 230, 790, 16, 'CANCELLED', true, MorasDash_PDF::rgb( '#B91C1C' ) );
			}
			if ( $compo ) {
				// Wording required at the top of a composition taxpayer's bill of supply.
				$p->text_right( self::R, 806, 7, 'Composition taxable person, not eligible to collect tax on supplies', false, self::MUTED );
			}
			$p->text_right( self::R, 774, 9, 'Invoice no: ' . $inv['invoice_no'] );
			$p->text_right( self::R, 762, 9, 'Issued: ' . gmdate( 'j M Y', (int) $inv['created_at'] ) );
			$p->text_right( self::R, 750, 9, 'Due: ' . gmdate( 'j M Y', (int) $inv['due_date'] ) );
			if ( ! empty( $inv['irn'] ) ) {
				$p->text_right( self::R, 738, 7, 'IRN: ' . $inv['irn'], false, self::MUTED );
				if ( ! empty( $inv['irn_ack_no'] ) ) {
					$p->text_right( self::R, 729, 7, 'Ack no: ' . $inv['irn_ack_no'] . ( ! empty( $inv['irn_ack_date'] ) ? '  Ack date: ' . $inv['irn_ack_date'] : '' ), false, self::MUTED );
				}
			}
			if ( (int) $inv['paid_at'] > 0 ) {
				$p->text_right( self::R, 716, 14, 'PAID', true, self::GREEN );
			}
			$this->y = min( $this->y, 700 );
			$p->line( self::L, $this->y, self::R, $this->y, 0.5, self::GREY );
			$this->y -= 16;
		} else {
			$p->text_right( self::R, 790, 9, 'Invoice ' . $this->inv_no . ' (continued)', false, self::MUTED );
			$this->y = self::TOP;
		}
	}

	private function billing_block( $inv ) {
		$p = $this->page;
		$start = $this->y;
		$p->text( self::L, $this->y, 8, 'BILLED TO', true, $this->accent );
		$y = $this->y - 14;
		$p->text( self::L, $y, 11, (string) $inv['customer_name'], true, self::INK );
		$y -= 13;
		if ( ! empty( $inv['customer_email'] ) ) {
			$p->text( self::L, $y, 9, (string) $inv['customer_email'], false, self::MUTED );
			$y -= 11;
		}
		foreach ( $this->lines( $inv['customer_address'] ?? '', 240, 9 ) as $ln ) {
			$p->text( self::L, $y, 9, $ln, false, self::MUTED );
			$y -= 11;
		}
		if ( ! empty( $inv['customer_gstin'] ) ) {
			$p->text( self::L, $y, 9, 'GSTIN: ' . $inv['customer_gstin'], false, self::INK );
			$y -= 11;
		}
		if ( ! empty( $inv['customer_country'] ) ) {
			$p->text( self::L, $y, 9, 'Country of destination: ' . $inv['customer_country'], false, self::MUTED );
			$y -= 11;
		}
		if ( ! empty( $inv['customer_state'] ) ) {
			// "Karnataka (29)" for a recognised state; older invoices with typed text print it as typed.
			$pos = MorasDash_GST_States::label( $inv['customer_state'] );
			$p->text( self::L, $y, 9, 'Place of supply: ' . ( $pos !== '' ? $pos : $inv['customer_state'] ), false, self::MUTED );
			$y -= 11;
		}
		$this->y = min( $this->y - 14, $y ) - 10;
		if ( ! empty( $inv['irn_qr'] ) ) {
			// E-invoice: the IRP's signed QR, beside the billing block on the right.
			if ( $this->draw_qr_text( (string) $inv['irn_qr'], $start, 110 ) ) {
				$p->text_right( self::R, $start - 122, 7, 'E-invoice QR (signed by IRP)', false, self::MUTED );
				$this->y = min( $this->y, $start - 134 );
			}
		}
	}

	/** Rule 46 endorsement on an export invoice, and the LUT it relies on. Nothing for a sale in India. */
	private function export_block( $inv ) {
		$type = (string) ( $inv['export_type'] ?? '' );
		if ( ! isset( MorasDash_Invoice_Model::EXPORT_ENDORSEMENT[ $type ] ) ) {
			return;
		}
		foreach ( $this->lines( MorasDash_Invoice_Model::EXPORT_ENDORSEMENT[ $type ], 495, 8 ) as $ln ) {
			$this->page->text( self::L, $this->y, 8, $ln, true, $this->accent );
			$this->y -= 10;
		}
		if ( $type === 'WOPAY' && MorasDash_Invoice_Model::lut_valid( $this->tpl, (int) $inv['created_at'] ) ) { // the LUT of the invoice's own year
			$fy = MorasDash_Invoice_Model::fy_label( (int) ( $this->tpl['lut_fy'] ?? 0 ) );
			$this->page->text( self::L, $this->y, 8, 'LUT ARN: ' . $this->tpl['lut_arn'] . ' (FY ' . $fy . ')', false, self::MUTED );
			$this->y -= 10;
		}
		$this->y -= 8;
	}

	/** Column positions. With HSN/SAC shown, the description column is narrower. */
	private function columns() {
		if ( $this->show_hsn ) {
			return array(
				'desc'   => 56,
				'desc_w' => 236,
				'hsn'    => 300,
				'qty'    => 380,
				'rate'   => 450,
				'amt'    => 539,
			);
		}
		return array(
			'desc'   => 56,
			'desc_w' => 280,
			'hsn'    => 0,
			'qty'    => 360,
			'rate'   => 440,
			'amt'    => 539,
		);
	}

	private function table_header() {
		$p = $this->page;
		$c = $this->columns();
		$p->rect( self::L, $this->y - 5, self::R - self::L, 18, $this->accent );
		$w = self::WHITE;
		$p->text( $c['desc'], $this->y, 9, 'Description', true, $w );
		if ( $this->show_hsn ) {
			$p->text( $c['hsn'], $this->y, 9, 'HSN/SAC', true, $w );
		}
		$p->text_right( $c['qty'], $this->y, 9, 'Qty', true, $w );
		$p->text_right( $c['rate'], $this->y, 9, 'Rate', true, $w );
		$p->text_right( $c['amt'], $this->y, 9, 'Amount', true, $w );
		$this->y -= 22;
	}

	private function item_row( $it, $amount ) {
		$c    = $this->columns();
		$desc = MorasDash_PDF::wrap( (string) ( $it['description'] ?? '' ), 9, $c['desc_w'] );
		$h    = count( $desc ) * 12 + 8;
		if ( $this->y - $h < self::BOTTOM ) {
			$this->new_page( false );
			$this->table_header();
		}
		$p = $this->page;
		$y = $this->y;
		foreach ( $desc as $ln ) {
			$p->text( $c['desc'], $y, 9, $ln, false, self::INK );
			$y -= 12;
		}
		$top = $this->y;
		if ( $this->show_hsn && ! empty( $it['hsn'] ) ) {
			$p->text( $c['hsn'], $top, 9, (string) $it['hsn'], false, self::MUTED );
		}
		$p->text_right( $c['qty'], $top, 9, MorasDash_Invoice_Model::qty_label( $it ) );
		$p->text_right( $c['rate'], $top, 9, ( $this->fmt )( (int) ( $it['rate'] ?? 0 ), $this->cur ) );
		$p->text_right( $c['amt'], $top, 9, ( $this->fmt )( (int) $amount, $this->cur ) );
		$this->y = $top - $h;
		$p->line( self::L, $this->y + 6, self::R, $this->y + 6, 0.3, self::GREY );
	}

	private static function pct( $v ) {
		return rtrim( rtrim( number_format( (float) $v, 2, '.', '' ), '0' ), '.' );
	}

	private function totals_block( $t, $inv ) {
		$rows = array( array( 'Subtotal', $t['subtotal'] ) );
		foreach ( $t['groups'] as $g ) {
			if ( $g['igst'] > 0 ) {
				$rows[] = array( 'IGST ' . self::pct( $g['rate'] ) . '%', $g['igst'] );
			} else {
				$half   = self::pct( $g['rate'] / 2 );
				$rows[] = array( 'CGST ' . $half . '%', $g['cgst'] );
				$rows[] = array( 'SGST ' . $half . '%', $g['sgst'] );
			}
		}
		if ( ! empty( $t['round_off'] ) ) {
			$rows[] = array( 'Round off', $t['round_off'] );
		}
		$need = 40 + 15 * count( $rows ) + 30;
		if ( $this->y - $need < self::BOTTOM ) {
			$this->new_page( false );
		}
		$p        = $this->page;
		$this->y -= 10;
		foreach ( $rows as $r ) {
			$p->text_right( 440, $this->y, 9, $r[0] );
			$p->text_right( self::R - 6, $this->y, 9, ( (int) $r[1] < 0 ? '-' : '' ) . ( $this->fmt )( abs( (int) $r[1] ), $inv['currency'] ) );
			$this->y -= 15;
		}
		$p->line( 380, $this->y + 9, self::R, $this->y + 9, 0.8, $this->accent );
		$p->text_right( 440, $this->y - 2, 11, ! empty( $t['reverse'] ) ? 'Total payable' : 'Total', true, self::INK );
		$p->text_right( self::R - 6, $this->y - 2, 11, ( $this->fmt )( (int) $t['total'], $inv['currency'] ), true, $this->accent );
		$this->y -= 26;

		$fx = (float) ( $inv['fx_rate'] ?? 0 );
		if ( $fx > 0 && strtoupper( (string) $inv['currency'] ) !== 'INR' ) {
			$inr = function ( $minor ) use ( $fx ) {
				return MorasDash_GST::format_inr( (int) round( $minor * $fx ) );
			};
			$line = 'Exchange rate: 1 ' . $inv['currency'] . ' = Rs ' . rtrim( rtrim( number_format( $fx, 4, '.', '' ), '0' ), '.' )
				. '.  In rupees: taxable value ' . $inr( $t['subtotal'] ) . ', GST ' . $inr( $t['tax'] ) . ', total ' . $inr( $t['total'] ) . '.';
			foreach ( $this->lines( $line, 495, 8 ) as $ln ) {
				$p->text( self::L, $this->y, 8, $ln, false, self::MUTED );
				$this->y -= 10;
			}
			$this->y -= 6;
		}

		if ( ! empty( $this->tpl['gstin'] ) && empty( $this->tpl['composition'] ) ) {
			// Rule 46(p): a tax invoice states whether tax is payable on reverse charge.
			$rc = ! empty( $t['reverse'] ) ? 'Tax payable on reverse charge: Yes. The GST shown is payable by the recipient.' : 'Tax payable on reverse charge: No';
			$p->text( self::L, $this->y, 8, $rc, ! empty( $t['reverse'] ), self::INK );
			$this->y -= 14;
		}

		if ( ! empty( $this->tpl['show_words'] ) ) {
			$words = MorasDash_Invoice_Model::amount_in_words( $t['total'], $inv['currency'] );
			$p->text( self::L, $this->y, 8, 'AMOUNT IN WORDS', true, $this->accent );
			$this->y -= 12;
			foreach ( $this->lines( $words, 495, 9 ) as $ln ) {
				$this->page->text( self::L, $this->y, 9, $ln, false, self::INK );
				$this->y -= 12;
			}
			$this->y -= 6;
		}
	}

	/** The sections after the totals, in the order the template chooses. Hidden sections are skipped. */
	private function payment_and_terms( $inv, $totals ) {
		$order = $this->tpl['bottom_order'] ?? MorasDash_Invoice_Model::DEFAULT_BOTTOM;
		foreach ( $order as $section ) {
			if ( $section === 'payment' ) {
				$this->payment_block( $inv, $totals );
			} elseif ( $section === 'notes' ) {
				$this->text_section( 'NOTES', $this->tpl['notes'] ?? '', 9, self::INK );
			} elseif ( $section === 'terms' ) {
				$this->text_section( 'TERMS', $this->tpl['terms'] ?? '', 8, self::MUTED );
			} elseif ( $section === 'custom' ) {
				$this->text_section( 'ADDITIONAL INFORMATION', $this->tpl['custom_block'] ?? '', 9, self::INK );
			}
		}
	}

	/** Bank details, UPI ID and the QR code. */
	private function payment_block( $inv, $totals ) {
		$tpl    = $this->tpl;
		$has_qr = ! empty( $tpl['show_upi_qr'] ) && ! empty( $tpl['upi_vpa'] );
		if ( trim( (string) ( $tpl['bank_details'] ?? '' ) ) === '' && empty( $tpl['upi_vpa'] ) ) {
			return;
		}
		$need = $has_qr ? 150 : 110;
		if ( $this->y - $need < 60 ) {
			$this->new_page( false );
		}
		$p   = $this->page;
		$top = $this->y;
		$p->text( self::L, $top, 8, 'PAYMENT', true, $this->accent );
		$y = $top - 14;
		foreach ( $this->lines( $tpl['bank_details'] ?? '', 300, 9 ) as $ln ) {
			$p->text( self::L, $y, 9, $ln );
			$y -= 12;
		}
		if ( ! empty( $tpl['upi_vpa'] ) ) {
			$p->text( self::L, $y, 9, 'UPI ID: ' . $tpl['upi_vpa'] );
			$y -= 12;
		}
		if ( $has_qr ) {
			$this->draw_qr( $inv, $totals, $top );
			$p->text( 430, $top - 118, 8, 'Scan to pay (UPI)', false, self::MUTED );
			$y = min( $y, $top - 128 );
		}
		$this->y = $y - 14;
	}

	/** A titled block of text. Long text continues on the next page instead of being cut off. */
	private function text_section( $title, $text, $size, $color ) {
		$lines = $this->lines( $text, 495, $size );
		if ( ! $lines ) {
			return;
		}
		if ( $this->y < 130 ) {
			$this->new_page( false );
		}
		$this->page->text( self::L, $this->y, 8, $title, true, $this->accent );
		$this->y -= 12;
		$step     = $size >= 9 ? 12 : 10;
		foreach ( $lines as $ln ) {
			if ( $this->y < 110 ) {
				$this->new_page( false );
			}
			$this->page->text( self::L, $this->y, $size, $ln, false, $color );
			$this->y -= $step;
		}
		$this->y -= 6;
	}

	/** "For <company>" and a signature line at the bottom right of the last page. */
	private function signature_block() {
		if ( $this->y < 130 ) {
			$this->new_page( false );
		}
		$p    = $this->page;
		$name = trim( (string) ( $this->tpl['signature_name'] ?? '' ) );
		$p->text_right( self::R, 128, 9, 'For ' . (string) $this->tpl['company_name'], true, self::INK );
		$p->line( 380, 96, self::R, 96, 0.5, self::GREY );
		$p->text_right( self::R, 84, 9, $name !== '' ? $name : 'Authorised signatory', false, self::MUTED );
	}

	/** Draws a UPI payment QR as filled squares (vector), with a quiet zone. */
	private function draw_qr( $inv, $totals, $top ) {
		$tpl = $this->tpl;
		$this->draw_qr_text( MorasDash_QR::upi_string( $tpl['upi_vpa'], $tpl['company_name'], $totals['total'] / 100, (string) $inv['invoice_no'] ), $top, 100 );
	}

	/** Draws any QR text at the right edge, $size points square. Returns false when it does not fit a QR. */
	private function draw_qr_text( $text, $top, $size ) {
		$grid = MorasDash_QR::matrix( $text );
		if ( ! $grid ) {
			return false;
		}
		$n    = count( $grid );
		$m    = $size / ( $n + 8 );
		$x0   = self::R - $size;
		$p    = $this->page;
		$p->rect( $x0 - 4, $top - $size - 4, $size + 8, $size + 8, self::WHITE );
		for ( $r = 0; $r < $n; $r++ ) {
			for ( $c = 0; $c < $n; $c++ ) {
				if ( ! empty( $grid[ $r ][ $c ] ) ) {
					$p->rect( $x0 + ( $c + 4 ) * $m, $top - ( $r + 5 ) * $m, $m, $m, array( 0, 0, 0 ) ); // 4-module quiet zone
				}
			}
		}
		return true;
	}

	/** Wraps text to a width, returning the lines. */
	private function lines( $text, $width, $size ) {
		$text = trim( (string) $text );
		if ( $text === '' ) {
			return array();
		}
		return MorasDash_PDF::wrap( $text, $size, $width );
	}
}
