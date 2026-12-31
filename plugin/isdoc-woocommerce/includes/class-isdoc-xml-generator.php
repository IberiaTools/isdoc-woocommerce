<?php
/**
 * ISDOC WooCommerce — Czech ISDOC 6.0.2 XML Invoice Generator.
 *
 * Generates valid XML conforming to http://isdoc.cz/namespace/2013 (version 6.0.2).
 * Operates 100% locally with zero external API calls.
 */

defined( 'ABSPATH' ) || exit;

class ISDOC_WC_XML_Generator {

	public const ISDOC_NAMESPACE = 'http://isdoc.cz/namespace/2013';
	public const ISDOC_VERSION   = '6.0.2';

	/**
	 * Escape text safely for XML 1.0 output.
	 */
	public function escape_xml( string $value ): string {
		$cleaned = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value );
		if ( null === $cleaned ) {
			$cleaned = $value;
		}
		return htmlspecialchars( $cleaned, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Format monetary amount strictly to 2 decimal places without thousands separator.
	 */
	public function format_amount( float $amount ): string {
		return number_format( round( $amount, 2 ), 2, '.', '' );
	}

	/**
	 * Generate a deterministic or RFC 4122 v4 UUID string.
	 */
	public function generate_uuid( string $seed = '' ): string {
		if ( '' !== $seed ) {
			$hash = md5( $seed );
			return sprintf(
				'%s-%s-4%s-%s-%s',
				substr( $hash, 0, 8 ),
				substr( $hash, 8, 4 ),
				substr( $hash, 13, 3 ),
				dechex( ( hexdec( substr( $hash, 16, 2 ) ) & 0x3f ) | 0x80 ) . substr( $hash, 18, 2 ),
				substr( $hash, 20, 12 )
			);
		}
		$bytes    = random_bytes( 16 );
		$bytes[6] = chr( ( ord( $bytes[6] ) & 0x0f ) | 0x40 );
		$bytes[8] = chr( ( ord( $bytes[8] ) & 0x3f ) | 0x80 );
		return vsprintf( '%s%s-%s-%s-%s-%s%s%s', str_split( bin2hex( $bytes ), 4 ) );
	}

	/**
	 * Build an ISDOC 6.0.2 XML invoice directly from a WooCommerce WC_Order.
	 *
	 * @param WC_Order $order             WooCommerce order instance (HPOS & legacy compatible).
	 * @param array    $supplier_settings Supplier profile saved in plugin settings.
	 * @param int      $document_type     ISDOC DocumentType (1 = Invoice, 2 = Credit Note).
	 */
	public function generate_from_order( WC_Order $order, array $supplier_settings, int $document_type = 1 ): string {
		$order_id     = (string) $order->get_id();
		$order_number = (string) $order->get_order_number();
		$created_dt   = $order->get_date_created();
		$paid_dt      = $order->get_date_paid();

		$issue_date     = $created_dt ? $created_dt->date( 'Y-m-d' ) : gmdate( 'Y-m-d' );
		$tax_point_date = $paid_dt ? $paid_dt->date( 'Y-m-d' ) : $issue_date;
		$due_date       = gmdate( 'Y-m-d', strtotime( $issue_date . ' +14 days' ) );

		$currency = strtoupper( (string) $order->get_currency() );
		if ( '' === $currency ) {
			$currency = 'CZK';
		}

		$customer_name = trim( (string) $order->get_billing_company() );
		if ( '' === $customer_name ) {
			$customer_name = trim( (string) $order->get_formatted_billing_full_name() );
		}
		if ( '' === $customer_name ) {
			$customer_name = 'Customer #' . $order_number;
		}

		$customer_ico = (string) $order->get_meta( '_billing_ico', true );
		if ( '' === $customer_ico ) {
			$customer_ico = (string) $order->get_meta( 'billing_ico', true );
		}
		$customer_dic = (string) $order->get_meta( '_billing_dic', true );
		if ( '' === $customer_dic ) {
			$customer_dic = (string) $order->get_meta( 'billing_dic', true );
		}

		$lines = array();
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$qty        = max( 1.0, (float) $item->get_quantity() );
			$line_ex    = (float) $item->get_total();
			$line_tax   = (float) $item->get_total_tax();
			$vat_pct    = $line_ex > 0 ? round( ( $line_tax / $line_ex ) * 100, 2 ) : 0.0;
			$product    = $item->get_product();
			$sku        = $product ? (string) $product->get_sku() : (string) $item->get_product_id();

			$lines[] = array(
				'description' => (string) $item->get_name(),
				'sku'         => $sku,
				'quantity'    => $qty,
				'unit_code'   => 'KUS',
				'total_ex'    => $line_ex,
				'total_tax'   => $line_tax,
				'vat_percent' => $vat_pct,
			);
		}

		// Include shipping line if shipping total > 0.
		$ship_ex  = (float) $order->get_shipping_total();
		$ship_tax = (float) $order->get_shipping_tax();
		if ( $ship_ex > 0 || $ship_tax > 0 ) {
			$ship_pct = $ship_ex > 0 ? round( ( $ship_tax / $ship_ex ) * 100, 2 ) : 0.0;
			$lines[]  = array(
				'description' => (string) ( $order->get_shipping_method() ?: __( 'Shipping', 'isdoc-woocommerce' ) ),
				'sku'         => 'SHIPPING',
				'quantity'    => 1.0,
				'unit_code'   => 'KUS',
				'total_ex'    => $ship_ex,
				'total_tax'   => $ship_tax,
				'vat_percent' => $ship_pct,
			);
		}

		// Include order fees if any.
		foreach ( $order->get_fees() as $fee ) {
			$fee_ex  = (float) $fee->get_total();
			$fee_tax = (float) $fee->get_total_tax();
			if ( 0.0 === $fee_ex && 0.0 === $fee_tax ) {
				continue;
			}
			$fee_pct = $fee_ex > 0 ? round( ( $fee_tax / $fee_ex ) * 100, 2 ) : 0.0;
			$lines[] = array(
				'description' => (string) $fee->get_name(),
				'sku'         => 'FEE',
				'quantity'    => 1.0,
				'unit_code'   => 'KUS',
				'total_ex'    => $fee_ex,
				'total_tax'   => $fee_tax,
				'vat_percent' => $fee_pct,
			);
		}

		$variable_symbol = preg_replace( '/\D+/', '', $order_number );
		if ( '' === $variable_symbol ) {
			$variable_symbol = preg_replace( '/\D+/', '', $order_id );
		}
		$variable_symbol = substr( $variable_symbol, 0, 10 );

		$payload = array(
			'document_type'   => $document_type,
			'id'              => $order_number,
			'uuid'            => $this->generate_uuid( 'isdoc-wc-' . $order_id . '-' . $order_number ),
			'issue_date'      => $issue_date,
			'tax_point_date'  => $tax_point_date,
			'due_date'        => $due_date,
			'currency'        => $currency,
			'note'            => (string) $order->get_customer_note(),
			'variable_symbol' => $variable_symbol,
			'supplier'        => array(
				'name'         => (string) ( $supplier_settings['company_name'] ?? get_bloginfo( 'name' ) ),
				'ico'          => (string) ( $supplier_settings['ico'] ?? '' ),
				'dic'          => (string) ( $supplier_settings['dic'] ?? '' ),
				'street'       => (string) ( $supplier_settings['street'] ?? '' ),
				'city'         => (string) ( $supplier_settings['city'] ?? '' ),
				'postcode'     => (string) ( $supplier_settings['postcode'] ?? '' ),
				'country'      => (string) ( $supplier_settings['country'] ?? 'CZ' ),
				'iban'         => (string) ( $supplier_settings['iban'] ?? '' ),
				'bank_account' => (string) ( $supplier_settings['bank_account'] ?? '' ),
				'bank_code'    => (string) ( $supplier_settings['bank_code'] ?? '' ),
				'bic'          => (string) ( $supplier_settings['bic'] ?? '' ),
			),
			'customer'        => array(
				'name'     => $customer_name,
				'ico'      => $customer_ico,
				'dic'      => $customer_dic,
				'street'   => trim( (string) $order->get_billing_address_1() . ' ' . (string) $order->get_billing_address_2() ),
				'city'     => (string) $order->get_billing_city(),
				'postcode' => (string) $order->get_billing_postcode(),
				'country'  => strtoupper( (string) ( $order->get_billing_country() ?: 'CZ' ) ),
				'email'    => (string) $order->get_billing_email(),
				'phone'    => (string) $order->get_billing_phone(),
			),
			'lines'           => $lines,
		);

		return $this->generate_from_data( $payload );
	}

	/**
	 * Pure-data ISDOC 6.0.2 XML builder.
	 *
	 * @param array $data Normalized invoice structure.
	 */
	public function generate_from_data( array $data ): string {
		$doc_type       = (int) ( $data['document_type'] ?? 1 );
		$invoice_id     = (string) ( $data['id'] ?? '1' );
		$uuid           = (string) ( $data['uuid'] ?? $this->generate_uuid( $invoice_id ) );
		$issue_date     = (string) ( $data['issue_date'] ?? gmdate( 'Y-m-d' ) );
		$tax_point_date = (string) ( $data['tax_point_date'] ?? $issue_date );
		$due_date       = (string) ( $data['due_date'] ?? $issue_date );
		$currency       = strtoupper( (string) ( $data['currency'] ?? 'CZK' ) );
		$note           = (string) ( $data['note'] ?? '' );
		$var_symbol     = (string) ( $data['variable_symbol'] ?? preg_replace( '/\D+/', '', $invoice_id ) );

		$supplier = $data['supplier'] ?? array();
		$customer = $data['customer'] ?? array();
		$lines    = $data['lines'] ?? array();

		$supplier_dic   = trim( (string) ( $supplier['dic'] ?? '' ) );
		$vat_applicable = '' !== $supplier_dic;

		$tax_buckets        = array();
		$total_tax_ex       = 0.0;
		$total_tax_amount   = 0.0;
		$total_tax_inc      = 0.0;
		$invoice_lines_xml  = '';
		$line_num           = 0;

		foreach ( $lines as $line ) {
			$line_num++;
			$qty        = max( 0.0001, (float) ( $line['quantity'] ?? 1.0 ) );
			$line_ex    = round( (float) ( $line['total_ex'] ?? 0.0 ), 2 );
			$line_tax   = round( (float) ( $line['total_tax'] ?? 0.0 ), 2 );
			$line_inc   = round( $line_ex + $line_tax, 2 );
			$unit_ex    = round( $line_ex / $qty, 2 );
			$unit_inc   = round( $line_inc / $qty, 2 );
			$vat_pct    = round( (float) ( $line['vat_percent'] ?? 0.0 ), 2 );
			$line_vat   = $vat_pct > 0 || $line_tax > 0;
			$unit_code  = (string) ( $line['unit_code'] ?? 'KUS' );
			$desc       = (string) ( $line['description'] ?? 'Item' );
			$sku        = (string) ( $line['sku'] ?? '' );

			$total_tax_ex     += $line_ex;
			$total_tax_amount += $line_tax;
			$total_tax_inc    += $line_inc;

			$pct_key = $this->format_amount( $vat_pct );
			if ( ! isset( $tax_buckets[ $pct_key ] ) ) {
				$tax_buckets[ $pct_key ] = array(
					'percent'    => $vat_pct,
					'taxable'    => 0.0,
					'tax'        => 0.0,
					'inclusive'  => 0.0,
					'applicable' => $line_vat,
				);
			}
			$tax_buckets[ $pct_key ]['taxable']   += $line_ex;
			$tax_buckets[ $pct_key ]['tax']       += $line_tax;
			$tax_buckets[ $pct_key ]['inclusive'] += $line_inc;

			$invoice_lines_xml .= "    <InvoiceLine>\n";
			$invoice_lines_xml .= '      <ID>' . $this->escape_xml( (string) $line_num ) . "</ID>\n";
			$invoice_lines_xml .= '      <InvoicedQuantity unitCode="' . $this->escape_xml( $unit_code ) . '">' . $this->escape_xml( (string) $qty ) . "</InvoicedQuantity>\n";
			$invoice_lines_xml .= '      <LineExtensionAmount>' . $this->format_amount( $line_ex ) . "</LineExtensionAmount>\n";
			$invoice_lines_xml .= '      <LineExtensionAmountTaxInclusive>' . $this->format_amount( $line_inc ) . "</LineExtensionAmountTaxInclusive>\n";
			$invoice_lines_xml .= '      <LineExtensionTaxAmount>' . $this->format_amount( $line_tax ) . "</LineExtensionTaxAmount>\n";
			$invoice_lines_xml .= '      <UnitPrice>' . $this->format_amount( $unit_ex ) . "</UnitPrice>\n";
			$invoice_lines_xml .= '      <UnitPriceTaxInclusive>' . $this->format_amount( $unit_inc ) . "</UnitPriceTaxInclusive>\n";
			$invoice_lines_xml .= "      <ClassifiedTaxCategory>\n";
			$invoice_lines_xml .= '        <Percent>' . $this->format_amount( $vat_pct ) . "</Percent>\n";
			$invoice_lines_xml .= "        <VATCalculationMethod>0</VATCalculationMethod>\n";
			$invoice_lines_xml .= '        <VATApplicable>' . ( $line_vat ? 'true' : 'false' ) . "</VATApplicable>\n";
			$invoice_lines_xml .= "      </ClassifiedTaxCategory>\n";
			$invoice_lines_xml .= "      <Item>\n";
			$invoice_lines_xml .= '        <Description>' . $this->escape_xml( $desc ) . "</Description>\n";
			if ( '' !== $sku ) {
				$invoice_lines_xml .= "        <SellersItemIdentification>\n";
				$invoice_lines_xml .= '          <ID>' . $this->escape_xml( $sku ) . "</ID>\n";
				$invoice_lines_xml .= "        </SellersItemIdentification>\n";
			}
			$invoice_lines_xml .= "      </Item>\n";
			$invoice_lines_xml .= "    </InvoiceLine>\n";
		}

		if ( empty( $tax_buckets ) ) {
			$tax_buckets['0.00'] = array(
				'percent'    => 0.0,
				'taxable'    => 0.0,
				'tax'        => 0.0,
				'inclusive'  => 0.0,
				'applicable' => false,
			);
		}

		$tax_subtotals_xml = '';
		foreach ( $tax_buckets as $bucket ) {
			$tax_subtotals_xml .= "    <TaxSubTotal>\n";
			$tax_subtotals_xml .= '      <TaxableAmount>' . $this->format_amount( $bucket['taxable'] ) . "</TaxableAmount>\n";
			$tax_subtotals_xml .= '      <TaxAmount>' . $this->format_amount( $bucket['tax'] ) . "</TaxAmount>\n";
			$tax_subtotals_xml .= '      <TaxInclusiveAmount>' . $this->format_amount( $bucket['inclusive'] ) . "</TaxInclusiveAmount>\n";
			$tax_subtotals_xml .= "      <AlreadyClaimedTaxableAmount>0.00</AlreadyClaimedTaxableAmount>\n";
			$tax_subtotals_xml .= "      <AlreadyClaimedTaxAmount>0.00</AlreadyClaimedTaxAmount>\n";
			$tax_subtotals_xml .= "      <AlreadyClaimedTaxInclusiveAmount>0.00</AlreadyClaimedTaxInclusiveAmount>\n";
			$tax_subtotals_xml .= '      <DifferenceTaxableAmount>' . $this->format_amount( $bucket['taxable'] ) . "</DifferenceTaxableAmount>\n";
			$tax_subtotals_xml .= '      <DifferenceTaxAmount>' . $this->format_amount( $bucket['tax'] ) . "</DifferenceTaxAmount>\n";
			$tax_subtotals_xml .= '      <DifferenceTaxInclusiveAmount>' . $this->format_amount( $bucket['inclusive'] ) . "</DifferenceTaxInclusiveAmount>\n";
			$tax_subtotals_xml .= "      <TaxCategory>\n";
			$tax_subtotals_xml .= '        <Percent>' . $this->format_amount( $bucket['percent'] ) . "</Percent>\n";
			$tax_subtotals_xml .= '        <VATApplicable>' . ( $bucket['applicable'] ? 'true' : 'false' ) . "</VATApplicable>\n";
			$tax_subtotals_xml .= "      </TaxCategory>\n";
			$tax_subtotals_xml .= "    </TaxSubTotal>\n";
		}

		$xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml .= '<Invoice xmlns="' . self::ISDOC_NAMESPACE . '" version="' . self::ISDOC_VERSION . '">' . "\n";
		$xml .= '  <DocumentType>' . $this->escape_xml( (string) $doc_type ) . "</DocumentType>\n";
		$xml .= '  <ID>' . $this->escape_xml( $invoice_id ) . "</ID>\n";
		$xml .= '  <UUID>' . $this->escape_xml( $uuid ) . "</UUID>\n";
		$xml .= '  <IssuingSystem>ISDOC WooCommerce ' . $this->escape_xml( defined( 'ISDOC_WC_VERSION' ) ? ISDOC_WC_VERSION : '0.1.0' ) . "</IssuingSystem>\n";
		$xml .= '  <IssueDate>' . $this->escape_xml( $issue_date ) . "</IssueDate>\n";
		$xml .= '  <TaxPointDate>' . $this->escape_xml( $tax_point_date ) . "</TaxPointDate>\n";
		$xml .= '  <VATApplicable>' . ( $vat_applicable ? 'true' : 'false' ) . "</VATApplicable>\n";
		$xml .= "  <ElectronicPossibilityAgreementReference/>\n";
		if ( '' !== trim( $note ) ) {
			$xml .= '  <Note>' . $this->escape_xml( $note ) . "</Note>\n";
		}
		$xml .= '  <LocalCurrencyCode>' . $this->escape_xml( $currency ) . "</LocalCurrencyCode>\n";
		$xml .= "  <CurrRate>1</CurrRate>\n";
		$xml .= "  <RefCurrRate>1</RefCurrRate>\n";

		$xml .= $this->render_party( 'AccountingSupplierParty', $supplier );
		$xml .= $this->render_party( 'AccountingCustomerParty', $customer );

		$xml .= "  <InvoiceLines>\n";
		$xml .= $invoice_lines_xml;
		$xml .= "  </InvoiceLines>\n";

		$xml .= "  <TaxTotal>\n";
		$xml .= $tax_subtotals_xml;
		$xml .= '    <TaxAmount>' . $this->format_amount( $total_tax_amount ) . "</TaxAmount>\n";
		$xml .= "  </TaxTotal>\n";

		$xml .= "  <LegalMonetaryTotal>\n";
		$xml .= '    <TaxExclusiveAmount>' . $this->format_amount( $total_tax_ex ) . "</TaxExclusiveAmount>\n";
		$xml .= '    <TaxInclusiveAmount>' . $this->format_amount( $total_tax_inc ) . "</TaxInclusiveAmount>\n";
		$xml .= "    <AlreadyClaimedTaxExclusiveAmount>0.00</AlreadyClaimedTaxExclusiveAmount>\n";
		$xml .= "    <AlreadyClaimedTaxInclusiveAmount>0.00</AlreadyClaimedTaxInclusiveAmount>\n";
		$xml .= '    <DifferenceTaxExclusiveAmount>' . $this->format_amount( $total_tax_ex ) . "</DifferenceTaxExclusiveAmount>\n";
		$xml .= '    <DifferenceTaxInclusiveAmount>' . $this->format_amount( $total_tax_inc ) . "</DifferenceTaxInclusiveAmount>\n";
		$xml .= "    <PayableRoundingAmount>0.00</PayableRoundingAmount>\n";
		$xml .= "    <PaidDepositsAmount>0.00</PaidDepositsAmount>\n";
		$xml .= '    <PayableAmount>' . $this->format_amount( $total_tax_inc ) . "</PayableAmount>\n";
		$xml .= "  </LegalMonetaryTotal>\n";

		$xml .= "  <PaymentMeans>\n";
		$xml .= "    <Payment>\n";
		$xml .= '      <PaidAmount>' . $this->format_amount( $total_tax_inc ) . "</PaidAmount>\n";
		$xml .= "      <PaymentMeansCode>42</PaymentMeansCode>\n";
		$xml .= "      <Details>\n";
		$xml .= '        <PaymentDueDate>' . $this->escape_xml( $due_date ) . "</PaymentDueDate>\n";
		if ( '' !== trim( (string) ( $supplier['bank_account'] ?? '' ) ) ) {
			$xml .= '        <ID>' . $this->escape_xml( (string) $supplier['bank_account'] ) . "</ID>\n";
		}
		if ( '' !== trim( (string) ( $supplier['bank_code'] ?? '' ) ) ) {
			$xml .= '        <BankCode>' . $this->escape_xml( (string) $supplier['bank_code'] ) . "</BankCode>\n";
		}
		if ( '' !== trim( (string) ( $supplier['iban'] ?? '' ) ) ) {
			$xml .= '        <IBAN>' . $this->escape_xml( (string) $supplier['iban'] ) . "</IBAN>\n";
		}
		if ( '' !== trim( (string) ( $supplier['bic'] ?? '' ) ) ) {
			$xml .= '        <BIC>' . $this->escape_xml( (string) $supplier['bic'] ) . "</BIC>\n";
		}
		if ( '' !== $var_symbol ) {
			$xml .= '        <VariableSymbol>' . $this->escape_xml( $var_symbol ) . "</VariableSymbol>\n";
		}
		$xml .= "      </Details>\n";
		$xml .= "    </Payment>\n";
		$xml .= "  </PaymentMeans>\n";
		$xml .= "</Invoice>\n";

		return $xml;
	}

	/**
	 * Render AccountingSupplierParty or AccountingCustomerParty block.
	 */
	private function render_party( string $tag, array $party ): string {
		$name     = trim( (string) ( $party['name'] ?? '' ) );
		$ico      = trim( (string) ( $party['ico'] ?? '' ) );
		$dic      = trim( (string) ( $party['dic'] ?? '' ) );
		$street   = trim( (string) ( $party['street'] ?? '' ) );
		$city     = trim( (string) ( $party['city'] ?? '' ) );
		$postcode = trim( (string) ( $party['postcode'] ?? '' ) );
		$country  = strtoupper( trim( (string) ( $party['country'] ?? 'CZ' ) ) );
		$email    = trim( (string) ( $party['email'] ?? '' ) );
		$phone    = trim( (string) ( $party['phone'] ?? '' ) );

		$country_name = 'CZ' === $country ? 'Česká republika' : $country;

		$out  = "  <{$tag}>\n";
		$out .= "    <Party>\n";
		$out .= "      <PartyIdentification>\n";
		$out .= '        <ID>' . $this->escape_xml( $ico ) . "</ID>\n";
		$out .= "      </PartyIdentification>\n";
		$out .= "      <PartyName>\n";
		$out .= '        <Name>' . $this->escape_xml( $name ) . "</Name>\n";
		$out .= "      </PartyName>\n";
		$out .= "      <PostalAddress>\n";
		$out .= '        <StreetName>' . $this->escape_xml( $street ) . "</StreetName>\n";
		$out .= "        <BuildingNumber/>\n";
		$out .= '        <CityName>' . $this->escape_xml( $city ) . "</CityName>\n";
		$out .= '        <PostalZone>' . $this->escape_xml( $postcode ) . "</PostalZone>\n";
		$out .= "        <Country>\n";
		$out .= '          <IdentificationCode>' . $this->escape_xml( $country ) . "</IdentificationCode>\n";
		$out .= '          <Name>' . $this->escape_xml( $country_name ) . "</Name>\n";
		$out .= "        </Country>\n";
		$out .= "      </PostalAddress>\n";
		if ( '' !== $dic ) {
			$out .= "      <PartyTaxScheme>\n";
			$out .= '        <CompanyID>' . $this->escape_xml( $dic ) . "</CompanyID>\n";
			$out .= "        <TaxScheme>VAT</TaxScheme>\n";
			$out .= "      </PartyTaxScheme>\n";
		}
		if ( '' !== $email || '' !== $phone ) {
			$out .= "      <Contact>\n";
			if ( '' !== $phone ) {
				$out .= '        <Telephone>' . $this->escape_xml( $phone ) . "</Telephone>\n";
			}
			if ( '' !== $email ) {
				$out .= '        <ElectronicMail>' . $this->escape_xml( $email ) . "</ElectronicMail>\n";
			}
			$out .= "      </Contact>\n";
		}
		$out .= "    </Party>\n";
		$out .= "  </{$tag}>\n";

		return $out;
	}
}
