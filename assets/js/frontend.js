/**
 * Coinsnap Comment Payments with Bitcoin – Frontend
 *
 * Responsibilities:
 *  1. Intercept native WordPress comment form submission.
 *  2. POST the form data to wp-comments-post.php via Fetch API.
 *  3. Parse the JSON invoice response from our PHP handler.
 *  4. Display a payment modal with QR code (qrcodejs) and a wallet button.
 *  5. Poll the REST status endpoint every 3 s until paid / expired / failed.
 *  6. On success, auto-close the modal and refresh the page.
 *
 * All user-visible strings come from wbppcData.i18n (server-translated).
 * No jQuery dependency.
 */

/* global wbppcData */
( function () {
    'use strict';

    // Guard – bail if localised data was not injected by PHP.
    if ( typeof window.wbppcData === 'undefined' ) {
        return;
    }

    var cfg = window.wbppcData;
    var i18n = cfg.i18n;

    // ── Polling configuration ─────────────────────────────────────────────
    var POLL_INTERVAL_MS = 3000;
    var MAX_POLL_CYCLES  = 40; // 40 × 3 s = 2 minutes

    // ── Module state ──────────────────────────────────────────────────────
    var pollTimer       = null;
    var pollCycle       = 0;
    var activeInvoiceId = null;

    // =========================================================================
    // Modal HTML template
    // =========================================================================

    function buildModalHtml() {
        return '<div id="wbppc-overlay" role="dialog" aria-modal="true" hidden>' +

            // Card: loading / success / error (centered box)
            '<div id="wbppc-card">' +
                // Loading state
                '<div id="wbppc-state-loading">' +
                    '<div class="wbppc-spinner" aria-hidden="true"></div>' +
                    '<p>' + escHtml( i18n.posting ) + '</p>' +
                '</div>' +

                // Success state (hidden initially)
                '<div id="wbppc-state-success" hidden>' +
                    '<span class="wbppc-success-icon" aria-hidden="true">\u26a1</span>' +
                    '<p id="wbppc-success-msg" class="wbppc-success-text"></p>' +
                '</div>' +

                // Error / expired state (hidden initially)
                '<div id="wbppc-state-error" hidden>' +
                    '<p id="wbppc-error-msg" class="wbppc-error-text"></p>' +
                    '<button id="wbppc-close-error" type="button" class="wbppc-btn">' + escHtml( i18n.close ) + '</button>' +
                '</div>' +
            '</div>' +

            // Payment state: full-screen Coinsnap/BTCPay checkout iframe
            '<div id="wbppc-state-payment" hidden>' +
                '<button id="wbppc-close" type="button" aria-label="' + escAttr( i18n.close ) + '">&times;</button>' +
                '<iframe id="wbppc-iframe" src="" title="' + escAttr( i18n.awaitingPayment ) + '" frameborder="0"></iframe>' +
            '</div>' +

        '</div>';
    }

    // =========================================================================
    // Modal lifecycle
    // =========================================================================

    function injectModal() {
        if ( document.getElementById( 'wbppc-overlay' ) ) {
            return;
        }
        var wrapper = document.createElement( 'div' );
        wrapper.innerHTML = buildModalHtml();
        document.body.appendChild( wrapper.firstElementChild );
        bindModalEvents();
    }

    function bindModalEvents() {
        document.getElementById( 'wbppc-close' ).addEventListener( 'click', closeModal );
        document.getElementById( 'wbppc-close-error' ).addEventListener( 'click', closeModal );

        // Click on the dark backdrop (in card states) closes the modal.
        document.getElementById( 'wbppc-overlay' ).addEventListener( 'click', function ( e ) {
            if ( e.target === this ) {
                closeModal();
            }
        } );

        // Escape key closes the modal.
        document.addEventListener( 'keydown', handleEscKey );
    }

    function handleEscKey( e ) {
        if ( e.key === 'Escape' ) {
            closeModal();
        }
    }

    function openModal() {
        var overlay = document.getElementById( 'wbppc-overlay' );
        overlay.removeAttribute( 'hidden' );
        document.body.style.overflow = 'hidden';
        showState( 'loading' );
    }

    function closeModal() {
        var overlay = document.getElementById( 'wbppc-overlay' );
        if ( overlay ) {
            overlay.setAttribute( 'hidden', '' );
        }
        // Reset iframe src to stop loading the checkout page.
        var iframe = document.getElementById( 'wbppc-iframe' );
        if ( iframe ) {
            iframe.src = '';
        }
        document.body.style.overflow = '';
        document.removeEventListener( 'keydown', handleEscKey );
        stopPolling();
    }

    /**
     * Switch the visible inner panel.
     *
     * @param {string} name  'loading' | 'payment' | 'success' | 'error'
     */
    function showState( name ) {
        var card      = document.getElementById( 'wbppc-card' );
        var paymentEl = document.getElementById( 'wbppc-state-payment' );

        if ( name === 'payment' ) {
            // Full-screen iframe — hide the centered card.
            if ( card ) { card.setAttribute( 'hidden', '' ); }
            if ( paymentEl ) { paymentEl.removeAttribute( 'hidden' ); }
        } else {
            // Centered card states (loading / success / error).
            if ( card ) { card.removeAttribute( 'hidden' ); }
            if ( paymentEl ) { paymentEl.setAttribute( 'hidden', '' ); }
            [ 'loading', 'success', 'error' ].forEach( function ( s ) {
                var el = document.getElementById( 'wbppc-state-' + s );
                if ( el ) {
                    if ( s === name ) { el.removeAttribute( 'hidden' ); }
                    else { el.setAttribute( 'hidden', '' ); }
                }
            } );
        }
    }

    // =========================================================================
    // Payment modal population
    // =========================================================================

    function showPaymentModal( invoiceId, paymentUrl ) {
        activeInvoiceId = invoiceId;

        // Embed the Coinsnap/BTCPay checkout page in the iframe.
        // Their page already shows the correct Lightning QR code, amount, and wallet button.
        var iframe = document.getElementById( 'wbppc-iframe' );
        if ( iframe ) {
            iframe.src = paymentUrl;
        }

        showState( 'payment' );
        startPolling( invoiceId );
    }

    // =========================================================================
    // Polling
    // =========================================================================

    function startPolling( invoiceId ) {
        pollCycle = 0;
        schedulePoll( invoiceId );
    }

    function schedulePoll( invoiceId ) {
        pollTimer = setTimeout( function () {
            doPoll( invoiceId );
        }, POLL_INTERVAL_MS );
    }

    function doPoll( invoiceId ) {
        pollCycle++;

        if ( pollCycle > MAX_POLL_CYCLES ) {
            onExpired();
            return;
        }

        fetch( cfg.statusUrl + encodeURIComponent( invoiceId ), {
            method:      'GET',
            credentials: 'same-origin',
            headers: {
                'X-WP-Nonce': cfg.restNonce,
            },
        } )
        .then( function ( response ) {
            return response.json();
        } )
        .then( function ( data ) {
            var status = data.status || 'pending';

            if ( data.paid || status === 'paid' ) {
                onPaid();
            } else if ( status === 'expired' ) {
                onExpired();
            } else if ( status === 'failed' ) {
                onFailed( i18n.paymentFailed );
            } else {
                // Still pending – keep polling.
                schedulePoll( invoiceId );
            }
        } )
        .catch( function () {
            // Transient network error – keep trying.
            schedulePoll( invoiceId );
        } );
    }

    function stopPolling() {
        if ( pollTimer !== null ) {
            clearTimeout( pollTimer );
            pollTimer = null;
        }
        pollCycle = 0;
        activeInvoiceId = null;
    }

    // =========================================================================
    // Payment outcome handlers
    // =========================================================================

    function onPaid() {
        stopPolling();

        // Use the custom confirmation message configured for this post type, or fall back to i18n.
        var successMsg = ( cfg.confirmationMessage && cfg.confirmationMessage.length > 0 )
            ? cfg.confirmationMessage
            : i18n.paymentConfirmed;
        var msgEl = document.getElementById( 'wbppc-success-msg' );
        if ( msgEl ) {
            msgEl.textContent = successMsg;
        }

        showState( 'success' );

        // Auto-close after 3.5 s and reload the page so the comment appears.
        setTimeout( function () {
            closeModal();
            reloadPage();
        }, 3500 );
    }

    function onExpired() {
        stopPolling();
        document.getElementById( 'wbppc-error-msg' ).textContent = i18n.paymentExpired;
        showState( 'error' );
    }

    function onFailed( message ) {
        stopPolling();
        document.getElementById( 'wbppc-error-msg' ).textContent = message || i18n.paymentFailed;
        showState( 'error' );
    }

    function reloadPage() {
        // Jump to the comments section if it exists, then reload.
        var comments = document.getElementById( 'comments' );
        if ( comments ) {
            window.location.hash = 'comments';
        }
        window.location.reload();
    }

    // =========================================================================
    // Comment form interception
    // =========================================================================

    function interceptCommentForm() {
        var form = document.getElementById( 'commentform' );
        if ( ! form ) {
            return;
        }

        var submitBtn = form.querySelector( '[type="submit"]' );

        form.addEventListener( 'submit', function ( e ) {
            e.preventDefault();
            e.stopImmediatePropagation();

            // Disable submit button and show processing text.
            var originalLabel = '';
            if ( submitBtn ) {
                originalLabel = submitBtn.textContent || submitBtn.value || '';
                submitBtn.disabled    = true;
                submitBtn.textContent = i18n.posting;
            }

            function restoreSubmit() {
                if ( submitBtn ) {
                    submitBtn.disabled    = false;
                    submitBtn.textContent = originalLabel;
                }
            }

            // Ensure the modal node exists in the DOM before opening.
            injectModal();
            openModal();

            var formData = new FormData( form );

            fetch( cfg.commentsPostUrl, {
                method:      'POST',
                body:        formData,
                credentials: 'same-origin',
            } )
            .then( function ( response ) {
                // Our PHP handler outputs JSON with Content-Type: application/json.
                // If we receive anything else (HTML redirect page) something went
                // wrong before our hook fired — surface a clean error.
                var ct = response.headers.get( 'content-type' ) || '';
                if ( ct.indexOf( 'application/json' ) === -1 ) {
                    throw new Error( i18n.unexpectedError );
                }
                return response.json();
            } )
            .then( function ( data ) {
                restoreSubmit();

                if ( data.success ) {
                    var invoiceId  = data.data.invoice_id;
                    var paymentUrl = data.data.payment_url;
                    var amountSats = data.data.amount_sats;
                    showPaymentModal( invoiceId, paymentUrl, amountSats );
                } else {
                    var msg = ( data.data && data.data.message )
                        ? data.data.message
                        : i18n.unexpectedError;
                    document.getElementById( 'wbppc-error-msg' ).textContent = msg;
                    showState( 'error' );
                }
            } )
            .catch( function ( err ) {
                restoreSubmit();
                document.getElementById( 'wbppc-error-msg' ).textContent =
                    err.message || i18n.unexpectedError;
                showState( 'error' );
            } );
        } );
    }

    // =========================================================================
    // Minimal XSS helpers (server strings are already escaped, but be explicit)
    // =========================================================================

    function escHtml( str ) {
        var d = document.createElement( 'div' );
        d.appendChild( document.createTextNode( String( str ) ) );
        return d.innerHTML;
    }

    function escAttr( str ) {
        return String( str )
            .replace( /&/g, '&amp;' )
            .replace( /"/g, '&quot;' )
            .replace( /'/g, '&#39;' )
            .replace( /</g, '&lt;' )
            .replace( />/g, '&gt;' );
    }

    // =========================================================================
    // Init
    // =========================================================================

    if ( document.readyState === 'loading' ) {
        document.addEventListener( 'DOMContentLoaded', interceptCommentForm );
    } else {
        interceptCommentForm();
    }

}() );
