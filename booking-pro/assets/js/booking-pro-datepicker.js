(function( $ ) {
    'use strict';

    function formatDate( date ) {
        var month = '' + ( date.getMonth() + 1 );
        var day = '' + date.getDate();
        var year = date.getFullYear();
        if ( month.length < 2 ) {
            month = '0' + month;
        }
        if ( day.length < 2 ) {
            day = '0' + day;
        }
        return [ year, month, day ].join( '-' );
    }

    function isDisabledDate( dateStr, data ) {
        if ( ! data.settings || ! data.settings.disabledDates ) {
            return false;
        }
        return data.settings.disabledDates.indexOf( dateStr ) !== -1;
    }

    function isDisabledDay( day, data ) {
        if ( ! data.settings || ! data.settings.disabledDays ) {
            return false;
        }
        return data.settings.disabledDays.indexOf( day ) !== -1;
    }

    function getAvailabilityMeta( dateStr, data ) {
        if ( ! data.dates || ! data.dates[ dateStr ] ) {
            return { reserved: 0 };
        }
        return data.dates[ dateStr ];
    }

    function beforeShowDay( date, data ) {
        var dateStr = formatDate( date );
        if ( isDisabledDate( dateStr, data ) || isDisabledDay( date.getDay(), data ) ) {
            return [ false, 'booking-pro-disabled', BookingProData.strings ? BookingProData.strings.disabled : '' ];
        }

        var meta = getAvailabilityMeta( dateStr, data );
        var lowStockThreshold = parseInt( data.settings.lowStock || 0, 10 );
        var className = 'booking-pro-available';
        var tooltip = '';

        if ( lowStockThreshold && meta.reserved >= lowStockThreshold ) {
            className += ' booking-pro-low-stock';
            tooltip = BookingProData.strings ? BookingProData.strings.lowStock : '';
        }

        return [ true, className, tooltip ];
    }

    function updateAvailabilityMessage( $container, start, end, data ) {
        var $output = $container.find( '.booking-pro-availability' );
        if ( ! start ) {
            $output.empty();
            return;
        }

        var message = BookingProData.strings ? BookingProData.strings.startDate + ': ' + start : start;
        if ( end ) {
            message += ' → ' + end;
        }

        $output.text( message );
    }

    function initDatepickers( $container, data ) {
        var numberOfDates = parseInt( data.numberOfDates || 1, 10 );
        var $start = $container.find( '#booking_pro_start_date' );
        var $end = $container.find( '#booking_pro_end_date' );

        $start.datepicker( {
            minDate: 0,
            dateFormat: 'yy-mm-dd',
            beforeShowDay: function( date ) {
                return beforeShowDay( date, data );
            },
            onSelect: function( dateText ) {
                if ( numberOfDates > 1 ) {
                    var date = $start.datepicker( 'getDate' );
                    if ( date ) {
                        $end.datepicker( 'option', 'minDate', date );
                    }
                }
                updateAvailabilityMessage( $container, dateText, $end.val(), data );
            }
        } );

        if ( numberOfDates > 1 && $end.length ) {
            $end.datepicker( {
                minDate: 0,
                dateFormat: 'yy-mm-dd',
                beforeShowDay: function( date ) {
                    return beforeShowDay( date, data );
                },
                onSelect: function( dateText ) {
                    updateAvailabilityMessage( $container, $start.val(), dateText, data );
                }
            } );
        }
    }

    $( function() {
        if ( 'undefined' === typeof BookingProData ) {
            return;
        }

        $( '.booking-pro-fields' ).each( function() {
            initDatepickers( $( this ), BookingProData );
        } );
    } );
})( jQuery );
