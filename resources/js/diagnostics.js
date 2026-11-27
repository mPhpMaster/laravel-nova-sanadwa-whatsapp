/*
 * WhatsApp diagnostics page inside Nova: Inertia page 'NovaWhatsApp.Diagnostics' that shows the
 * Blade page (DiagnosticsController@show) in an iframe sized to the space under the Nova bar, so the
 * side menu stays visible. No Nova rebuild needed.
 */
(function () {
    'use strict';

    if (!window.Nova || !window.Vue) return;

    var h = Vue.h;

    var Page = {
        name: 'NovaWhatsAppDiagnostics',
        props: { src: String, title: String },
        mounted: function () {
            var self = this;
            this._fit = function () {
                var el = self.$el && self.$el.querySelector('iframe');
                if (!el) return;
                el.style.height = Math.max(420, Math.floor(window.innerHeight - el.getBoundingClientRect().top - 16)) + 'px';
            };
            [0, 100, 400, 1000].forEach(function (ms) { setTimeout(self._fit, ms); });
            window.addEventListener('resize', this._fit);
        },
        unmounted: function () {
            window.removeEventListener('resize', this._fit);
        },
        render: function () {
            var Head = Vue.resolveComponent('Head');
            var self = this;

            return h('div', [
                h(Head, { title: this.title }),
                h('iframe', {
                    src: this.src,
                    title: this.title,
                    onLoad: function () { self._fit && self._fit(); },
                    style: 'width:100%;height:70vh;border:0;border-radius:12px;display:block;background:transparent',
                }),
            ]);
        },
    };

    Nova.booting(function () {
        Nova.inertia('NovaWhatsApp.Diagnostics', Page);
    });
})();
