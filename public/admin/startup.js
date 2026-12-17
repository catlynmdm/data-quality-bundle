/*
 * Classic /admin integration: a "Data Quality" main menu and a "Data Quality" tab on objects
 * whose class has an active quality profile. Both load the bundle's own UI in an iframe.
 */
catlyn.registerNS('catlyn.dataQuality.classicAdmin');

catlyn.dataQuality.classicAdmin = Class.create({
    base: '/admin/catlyn/data-quality',
    classCache: null,
    classCacheAt: 0,

    initialize: function () {
        document.addEventListener(catlyn.events.preMenuBuild, this.onMenu.bind(this));
        document.addEventListener(catlyn.events.postOpenObject, this.onOpenObject.bind(this));
        document.addEventListener(catlyn.events.postSaveObject, this.onSaveObject.bind(this));
    },

    user: function () {
        return catlyn.globalmanager.get('user');
    },

    // Texts come from js/i18n.js (loaded just before this file), in the admin user's language.
    i18n: function () {
        if (!this.texts) {
            var user = this.user();
            var lang = (user && user.language) || (catlyn.settings && catlyn.settings.language) || 'en';
            this.texts = window.CatlynDataQualityI18n
                ? window.CatlynDataQualityI18n.create(lang)
                : {lang: 'en', t: function (key) { return key; }};
        }
        return this.texts;
    },

    t: function (key) {
        return this.i18n().t(key);
    },

    canView: function () {
        var user = this.user();
        return !!(user && (user.admin || user.isAllowed('catlyn_dq_view') || user.isAllowed('catlyn_dq_manage')));
    },

    open: function (page) {
        var id = 'catlyn_dq_' + page.replace(/\W+/g, '_');
        var src = this.base + '?embed=1&lang=' + encodeURIComponent(this.i18n().lang) + '#/' + page;
        catlyn.helpers.openGenericIframeWindow(id, src, 'catlyn_dq_nav_icon', this.t('app.name'));
    },

    onMenu: function (e) {
        var menu = e.detail.menu;
        if (!menu || !this.canView()) {
            return;
        }
        var canManage = this.user().admin || this.user().isAllowed('catlyn_dq_manage');
        var items = [
            {text: this.t('nav.overview'), iconCls: 'catlyn_dq_nav_icon', handler: this.open.bind(this, 'overview')},
            {text: this.t('classic.profiles'), iconCls: 'catlyn_dq_nav_icon_rules', handler: this.open.bind(this, 'profiles')},
            {text: this.t('classic.objects'), iconCls: 'catlyn_dq_nav_icon_objects', handler: this.open.bind(this, 'objects')},
            {text: this.t('nav.history'), iconCls: 'catlyn_dq_nav_icon_history', handler: this.open.bind(this, 'history')}
        ];
        if (canManage) {
            items.push('-');
            items.push({text: this.t('classic.transfer'), iconCls: 'catlyn_dq_nav_icon_transfer', handler: this.open.bind(this, 'transfer')});
        }

        menu.catlynDataQuality = {
            label: this.t('app.name'),
            iconCls: 'catlyn_dq_main_icon',
            priority: 45,
            items: items,
            shadow: false,
            cls: 'catlyn_navigation_flyout'
        };
    },

    // class ids with an active profile, cached for a minute so opening objects stays fast
    activeClasses: function (callback) {
        if (this.classCache && Date.now() - this.classCacheAt < 60000) {
            callback(this.classCache);
            return;
        }
        Ext.Ajax.request({
            url: this.base + '/api/profiles',
            method: 'GET',
            success: function (response) {
                var ids = {};
                try {
                    var data = Ext.decode(response.responseText);
                    (data.profiles || data || []).forEach(function (p) {
                        if (p.active) {
                            ids[p.classId] = true;
                        }
                    });
                } catch (err) {
                    ids = {};
                }
                this.classCache = ids;
                this.classCacheAt = Date.now();
                callback(ids);
            }.bind(this),
            failure: function () {
                callback({});
            }
        });
    },

    onOpenObject: function (e) {
        var object = e.detail.object;
        if (e.detail.type !== 'object' || !object || !object.tabbar || !object.data || !this.canView()) {
            return;
        }
        var classId = object.data.general && object.data.general.classId;
        this.activeClasses(function (ids) {
            if (!ids[classId] || object.catlynDqTab || object.tabbar.isDestroyed) {
                return;
            }
            var frameId = 'catlyn_dq_frame_' + object.id;
            var frameTitle = Ext.util.Format.htmlEncode(this.t('classic.frameTitle'));
            var tab = new Ext.Panel({
                title: this.t('app.name'),
                iconCls: 'catlyn_dq_nav_icon',
                border: false,
                layout: 'fit',
                html: '<iframe id="' + frameId + '" class="catlyn-dq-frame" title="' + frameTitle + '"></iframe>',
                listeners: {
                    activate: function () {
                        var frame = document.getElementById(frameId);
                        if (frame && !frame.getAttribute('src')) {
                            frame.setAttribute('src', this.base + '/object/' + encodeURIComponent(object.id) + '?embed=1&lang=' + encodeURIComponent(this.i18n().lang));
                        }
                    }.bind(this)
                }
            });
            object.catlynDqTab = tab;
            object.catlynDqFrameId = frameId;
            object.tabbar.add(tab);
        }.bind(this));
    },

    onSaveObject: function (e) {
        var object = e.detail.object;
        if (!object || !object.catlynDqFrameId) {
            return;
        }
        var frame = document.getElementById(object.catlynDqFrameId);
        if (frame && frame.contentWindow && frame.getAttribute('src')) {
            // the server recalculates on save; give it a moment, then ask the tab to reload
            window.setTimeout(function () {
                frame.contentWindow.postMessage({type: 'catlyn-dq-refresh'}, window.location.origin);
            }, 800);
        }
    }
});

new catlyn.dataQuality.classicAdmin();
