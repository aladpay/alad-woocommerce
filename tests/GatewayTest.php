<?php
/**
 * Gateway behaviour tests.
 *
 * @package Alad_WooCommerce
 */

// phpcs:disable

use PHPUnit\Framework\TestCase;

final class GatewayTest extends TestCase {

	protected function setUp(): void {
		Fake::reset();
		Fake::$options['woocommerce_alad_settings'] = array(
			'enabled'  => 'yes',
			'api_key'  => 'lk_test_key',
			'base_url' => 'https://api.test/',
		);
	}

	private function gateway(): WC_Gateway_Alad {
		return new WC_Gateway_Alad();
	}

	private function pending_order( $id = 42, $total = 250.0 ): WC_Order {
		$order = new WC_Order( $id, $total );
		$order->update_meta_data( '_alad_order_id', 'LK1' );
		$order->update_meta_data( '_alad_token', 'tok_1' );
		return $order;
	}

	public function test_availability_needs_key_and_etb(): void {
		$this->assertTrue( $this->gateway()->is_available() );

		Fake::$currency = 'USD';
		$this->assertFalse( $this->gateway()->is_available() );

		Fake::$currency = 'ETB';
		Fake::$options['woocommerce_alad_settings']['api_key'] = '';
		$this->assertFalse( $this->gateway()->is_available() );
	}

	public function test_process_payment_creates_checkout_and_redirects(): void {
		$order = new WC_Order( 7, 1234.5 );
		Fake::respond(
			201,
			array(
				'success' => true,
				'order_id' => 'LK77',
				'pay_url' => 'https://pay.alad.et/LK77',
				'data' => array( 'token' => 'tok_77', 'totalAmount' => 1234.5, 'currency' => 'ETB' ),
			)
		);

		$result = $this->gateway()->process_payment( 7 );

		$this->assertSame( array( 'result' => 'success', 'redirect' => 'https://pay.alad.et/LK77' ), $result );
		$this->assertSame( 'LK77', $order->get_meta( '_alad_order_id' ) );
		$this->assertSame( 'tok_77', $order->get_meta( '_alad_token' ) );
		$this->assertSame( 'pending', $order->status );

		$req = Fake::$requests[0];
		$this->assertSame( 'POST', $req['method'] );
		$this->assertSame( 'https://api.test/api/v1/checkout/session', $req['url'] );
		$this->assertSame( 'Bearer lk_test_key', $req['args']['headers']['Authorization'] );
		$body = json_decode( $req['args']['body'], true );
		$this->assertSame( 1234.5, $body['amount'] );
		$this->assertSame( 'https://shop.test/checkout/order-received/7/', $body['success_url'] );
		$this->assertSame( 'https://shop.test/?wc-api=alad_webhook', $body['callback_url'] );
		$this->assertSame( '7', $body['metadata']['wc_order_id'] );
		$this->assertSame( 'Abebe Kebede', $body['name'] );
		$this->assertArrayNotHasKey( 'expires_minutes', $body, 'empty values are not sent' );
	}

	public function test_process_payment_api_error_shows_notice(): void {
		new WC_Order( 8, 100.0 );
		Fake::respond( 401, array( 'error' => true, 'msg' => 'invalid api key' ) );

		$this->assertSame( array( 'result' => 'failure' ), $this->gateway()->process_payment( 8 ) );
		$this->assertCount( 1, Fake::$notices );
	}

	public function test_webhook_marks_order_paid_after_api_recheck(): void {
		$order = $this->pending_order();
		Fake::respond( 200, array( 'checkout' => array( 'order_id' => 'LK1', 'status' => 'paid', 'amount' => 250, 'currency' => 'ETB', 'payment_method' => 'telebirr', 'payment_reference' => 'CH12345' ) ) );

		$res = $this->gateway()->process_webhook( json_encode( array( 'order_id' => 'LK1', 'status' => 'paid', 'metadata' => array( 'wc_order_id' => '42' ) ) ) );

		$this->assertSame( array( 200, array( 'received' => true ) ), $res );
		$this->assertSame( 'processing', $order->status );
		$this->assertSame( 'CH12345', $order->payment_completed_with );
		$this->assertSame( 'https://api.test/api/v1/checkouts/tok_1', Fake::$requests[0]['url'] );
	}

	public function test_forged_webhook_does_not_mark_paid(): void {
		$order = $this->pending_order();
		// The payload claims "paid", but Alad says the session is still pending.
		Fake::respond( 200, array( 'checkout' => array( 'order_id' => 'LK1', 'status' => 'pending', 'amount' => 250 ) ) );

		$this->gateway()->process_webhook( json_encode( array( 'order_id' => 'LK1', 'status' => 'paid' ) ) );

		$this->assertSame( 'pending', $order->status );
		$this->assertNull( $order->payment_completed_with );
	}

	public function test_underpayment_goes_on_hold(): void {
		$order = $this->pending_order( 42, 250.0 );
		Fake::respond( 200, array( 'checkout' => array( 'order_id' => 'LK1', 'status' => 'completed', 'amount' => 200, 'currency' => 'ETB' ) ) );

		$this->gateway()->process_webhook( json_encode( array( 'order_id' => 'LK1' ) ) );

		$this->assertSame( 'on-hold', $order->status );
		$this->assertNull( $order->payment_completed_with );
	}

	public function test_cancelled_and_expired_sessions(): void {
		$a = $this->pending_order( 1 );
		$a->update_meta_data( '_alad_order_id', 'LKA' );
		$b = $this->pending_order( 2 );
		$b->update_meta_data( '_alad_order_id', 'LKB' );
		Fake::respond( 200, array( 'checkout' => array( 'order_id' => 'LKA', 'status' => 'cancelled' ) ) );
		Fake::respond( 200, array( 'checkout' => array( 'order_id' => 'LKB', 'status' => 'expired' ) ) );

		$gw = $this->gateway();
		$gw->process_webhook( json_encode( array( 'order_id' => 'LKA' ) ) );
		$gw->process_webhook( json_encode( array( 'order_id' => 'LKB' ) ) );

		$this->assertSame( 'cancelled', $a->status );
		$this->assertSame( 'failed', $b->status );
	}

	public function test_session_mismatch_is_ignored(): void {
		$order = $this->pending_order();
		Fake::respond( 200, array( 'checkout' => array( 'order_id' => 'LK_OTHER', 'status' => 'paid', 'amount' => 250 ) ) );

		$this->gateway()->process_webhook( json_encode( array( 'order_id' => 'LK1' ) ) );

		$this->assertSame( 'pending', $order->status );
	}

	public function test_unknown_order_and_bad_payload(): void {
		$gw = $this->gateway();
		$this->assertSame( 200, $gw->process_webhook( json_encode( array( 'order_id' => 'NOPE' ) ) )[0] );
		$this->assertSame( 400, $gw->process_webhook( 'not json' )[0] );
		$this->assertCount( 0, Fake::$requests );
	}

	public function test_api_outage_asks_for_retry(): void {
		$this->pending_order();
		Fake::respond( 502, array( 'error' => true, 'msg' => 'upstream down' ) );

		$this->assertSame( 503, $this->gateway()->process_webhook( json_encode( array( 'order_id' => 'LK1' ) ) )[0] );
	}

	public function test_paid_order_is_not_rechecked(): void {
		$order         = $this->pending_order();
		$order->status = 'processing';

		$this->gateway()->sync_order( $order );

		$this->assertCount( 0, Fake::$requests );
	}

	public function test_return_page_syncs_pending_order(): void {
		$order = $this->pending_order();
		Fake::respond( 200, array( 'checkout' => array( 'order_id' => 'LK1', 'status' => 'paid', 'amount' => 250, 'currency' => 'ETB' ) ) );

		$this->gateway()->handle_return( 42 );

		$this->assertSame( 'processing', $order->status );
		$this->assertSame( 'LK1', $order->payment_completed_with, 'falls back to the Alad id when there is no reference' );
	}
}
