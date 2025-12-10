/**
 * AliDropship Public JavaScript
 */

(function($) {
    'use strict';

    // Initialize on DOM ready
    $(document).ready(function() {
        AliDropshipPublic.init();
    });

    var AliDropshipPublic = {
        init: function() {
            this.initLightbox();
            this.initCountdown();
            this.initStockIndicator();
        },

        // Image Lightbox
        initLightbox: function() {
            var $lightbox = $('<div class="ali-lightbox"><button class="ali-lightbox-close">&times;</button><img src="" alt=""></div>');
            $('body').append($lightbox);

            $(document).on('click', '.ali-review-images img', function() {
                var src = $(this).attr('src').replace('_100x100', '_640x640');
                $lightbox.find('img').attr('src', src);
                $lightbox.addClass('active');
            });

            $lightbox.on('click', function(e) {
                if ($(e.target).hasClass('ali-lightbox') || $(e.target).hasClass('ali-lightbox-close')) {
                    $lightbox.removeClass('active');
                }
            });

            $(document).on('keyup', function(e) {
                if (e.key === 'Escape') {
                    $lightbox.removeClass('active');
                }
            });
        },

        // Countdown Timer
        initCountdown: function() {
            var $countdown = $('.ali-countdown');
            if (!$countdown.length) return;

            var endTime = $countdown.data('end');
            if (!endTime) return;

            var endDate = new Date(endTime).getTime();

            var updateCountdown = function() {
                var now = new Date().getTime();
                var distance = endDate - now;

                if (distance < 0) {
                    $countdown.hide();
                    return;
                }

                var days = Math.floor(distance / (1000 * 60 * 60 * 24));
                var hours = Math.floor((distance % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
                var minutes = Math.floor((distance % (1000 * 60 * 60)) / (1000 * 60));
                var seconds = Math.floor((distance % (1000 * 60)) / 1000);

                $countdown.find('.days .ali-countdown-value').text(days);
                $countdown.find('.hours .ali-countdown-value').text(hours);
                $countdown.find('.minutes .ali-countdown-value').text(minutes);
                $countdown.find('.seconds .ali-countdown-value').text(seconds);
            };

            updateCountdown();
            setInterval(updateCountdown, 1000);
        },

        // Stock Indicator
        initStockIndicator: function() {
            var $indicator = $('.ali-stock-indicator');
            if (!$indicator.length) return;

            var stock = parseInt($indicator.data('stock'), 10);
            var maxStock = parseInt($indicator.data('max-stock'), 10) || 100;
            var percentage = Math.min(100, (stock / maxStock) * 100);

            var $bar = $indicator.find('.ali-stock-bar-fill');
            $bar.css('width', percentage + '%');

            if (percentage > 50) {
                $bar.addClass('high');
            } else if (percentage > 20) {
                $bar.addClass('medium');
            }
        }
    };

    // Expose to global
    window.AliDropshipPublic = AliDropshipPublic;

})(jQuery);
