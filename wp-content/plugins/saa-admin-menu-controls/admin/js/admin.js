/**
 * SAA Admin Menu Controls settings page interactions.
 * Vanilla JS, no dependencies. Handles tab switching, live role status,
 * option-chip highlighting, and the master-disabled visual state.
 */
( function () {
        'use strict';

        function ready( fn ) {
                if ( document.readyState !== 'loading' ) {
                        fn();
                } else {
                        document.addEventListener( 'DOMContentLoaded', fn );
                }
        }

        ready( function () {
                var wrap = document.querySelector( '.saamc-wrap' );
                if ( ! wrap ) {
                        return;
                }

                var tabs   = Array.prototype.slice.call( wrap.querySelectorAll( '.saamc-tab' ) );
                var panels = Array.prototype.slice.call( wrap.querySelectorAll( '[data-saamc-panel]' ) );

                function activate( tabKey ) {
                        var matched = false;

                        tabs.forEach( function ( tab ) {
                                var isActive = tab.getAttribute( 'data-saamc-tab' ) === tabKey;
                                tab.setAttribute( 'aria-selected', isActive ? 'true' : 'false' );
                                if ( isActive ) {
                                        matched = true;
                                }
                        } );

                        panels.forEach( function ( panel ) {
                                var isActive = panel.getAttribute( 'data-saamc-panel' ) === tabKey;
                                panel.classList.toggle( 'is-active', isActive );
                        } );

                        if ( matched ) {
                                try {
                                        history.replaceState( null, '', '#' + tabKey );
                                } catch ( e ) {
                                        window.location.hash = tabKey;
                                }
                        }
                }

                // Tab clicks.
                tabs.forEach( function ( tab ) {
                        tab.addEventListener( 'click', function () {
                                activate( tab.getAttribute( 'data-saamc-tab' ) );
                        } );
                        // Keyboard: left/right arrow navigation.
                        tab.addEventListener( 'keydown', function ( e ) {
                                var idx = tabs.indexOf( tab );
                                if ( 'ArrowRight' === e.key && idx < tabs.length - 1 ) {
                                        tabs[ idx + 1 ].focus();
                                        activate( tabs[ idx + 1 ].getAttribute( 'data-saamc-tab' ) );
                                } else if ( 'ArrowLeft' === e.key && idx > 0 ) {
                                        tabs[ idx - 1 ].focus();
                                        activate( tabs[ idx - 1 ].getAttribute( 'data-saamc-tab' ) );
                                }
                        } );
                } );

                // "Go to role" chips on the General tab.
                wrap.querySelectorAll( '[data-saamc-goto]' ).forEach( function ( el ) {
                        el.addEventListener( 'click', function () {
                                activate( el.getAttribute( 'data-saamc-goto' ) );
                        } );
                } );

                // Open tab from URL hash, else default to first tab.
                var initial = ( window.location.hash || '' ).replace( '#', '' );
                var valid   = tabs.some( function ( t ) {
                        return t.getAttribute( 'data-saamc-tab' ) === initial;
                } );
                activate( valid ? initial : ( tabs[ 0 ] && tabs[ 0 ].getAttribute( 'data-saamc-tab' ) ) );

                // Live per-role status dots reflect the enable toggle.
                wrap.querySelectorAll( '[data-saamc-role-toggle]' ).forEach( function ( input ) {
                        input.addEventListener( 'change', function () {
                                var slug = input.getAttribute( 'data-saamc-role-toggle' );
                                wrap.querySelectorAll( '[data-saamc-dot-for="' + slug + '"]' ).forEach( function ( dot ) {
                                        dot.classList.toggle( 'is-on', input.checked );
                                } );
                        } );
                } );

                // Option-chip highlight follows its checkbox.
                wrap.querySelectorAll( '.saamc-optchip input[type="checkbox"]' ).forEach( function ( cb ) {
                        cb.addEventListener( 'change', function () {
                                cb.closest( '.saamc-optchip' ).classList.toggle( 'is-checked', cb.checked );
                        } );
                } );

                // Segmented mode toggle (Hide selected / Show only selected).
                wrap.querySelectorAll( '.saamc-segmented' ).forEach( function ( group ) {
                        group.querySelectorAll( 'input[type="radio"]' ).forEach( function ( radio ) {
                                radio.addEventListener( 'change', function () {
                                        group.querySelectorAll( '.saamc-seg' ).forEach( function ( seg ) {
                                                var input = seg.querySelector( 'input[type="radio"]' );
                                                seg.classList.toggle( 'is-active', !! input && input.checked );
                                        } );
                                } );
                        } );
                } );

                // Master toggle dims the config visually when off.
                var master = document.getElementById( 'saamc-master-toggle' );
                if ( master ) {
                        master.addEventListener( 'change', function () {
                                wrap.classList.toggle( 'saamc-is-disabled', ! master.checked );
                        } );
                }
        } );
}() );
