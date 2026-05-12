/* global jQuery, document */
( function ( $ ) {
    'use strict';

    // =========================================================================
    // Provider section visibility
    // =========================================================================

    /**
     * Show/hide credential sections based on the selected provider.
     */
    function toggleProviderSections() {
        var provider    = $( '#wbppc_payment_provider' ).val();
        var $coinsnap   = $( '#wbppc_coinsnap_store_id, #wbppc_coinsnap_api_key' ).closest( 'tr' );
        var $btcpay     = $( '#wbppc_btcpay_host, #wbppc_btcpay_store_id, #wbppc_btcpay_api_key' ).closest( 'tr' );
        var $csHeading  = $( '#wbppc_coinsnap_store_id' ).closest( 'table' ).prev( 'h2' );
        var $bpHeading  = $( '#wbppc_btcpay_host' ).closest( 'table' ).prev( 'h2' );

        if ( provider === 'coinsnap' ) {
            $coinsnap.show();
            $csHeading.show();
            $btcpay.hide();
            $bpHeading.hide();
        } else {
            $coinsnap.hide();
            $csHeading.hide();
            $btcpay.show();
            $bpHeading.show();
        }
    }

    $( document ).ready( function () {
        toggleProviderSections();
        $( '#wbppc_payment_provider' ).on( 'change', toggleProviderSections );
    } );

}( jQuery ) );
