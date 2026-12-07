const fallbackLogo = 'https://www.qjyzt.cn/assets/img/admin-zhida-icon.png';

Component({
    data: {visible:false, consent:false, busy:false, setup:false, error:'', nickname:'', avatar:''},
    methods: {
        open(afterLogin) {
            if (this.data.visible) return;
            this.afterLogin = afterLogin;
            const global = getApp().globalData;
            const configured = global.config && global.config.logo;
            const logo = typeof configured === 'string' && configured
                ? (/^https:\/\//i.test(configured) ? configured : global.storageBaseUri + configured)
                : fallbackLogo;
            this.setData({visible:true, consent:false, busy:false, setup:false, error:'', nickname:'', avatar:'', logo});
        },
        restoreLogo() {
            if (this.data.logo !== fallbackLogo) this.setData({logo:fallbackLogo});
        },
        close() {
            if (this.data.busy) return;
            // 取消授权时清除回调，补充资料完成或跳过后才继续原操作。
            const resume = this.data.setup && this.afterLogin;
            this.afterLogin = null;
            this.setData({visible:false}, () => { if (resume) resume(); });
        },
        blockScroll() {},
        pageVm() {
            const pages = getCurrentPages();
            const page = pages[pages.length - 1];
            return (page && page.$vm) || getApp().$vm || getApp();
        },
        openPrivacy() {
            if (typeof wx.openPrivacyContract === 'function') {
                wx.openPrivacyContract({fail:() => this.setData({error:'隐私指引暂时无法打开，请稍后重试。'})});
            }
        },
        changeConsent(event) {
            this.setData({consent:event.detail.value.includes('yes'),error:''});
        },
        requireConsent() {
            if (!this.data.consent) this.setData({error:'请先勾选同意，再授权手机号登录。'});
        },
        fail(message) {
            this.setData({busy:false,error:message || '操作未完成，请重试。'});
        },
        authorize(event) {
            if (!this.data.consent || this.data.busy) return;
            const phoneCode = event.detail && event.detail.code;
            if (!phoneCode) { this.fail('手机号未授权，请重试或继续浏览。'); return; }
            this.setData({busy:true,error:''});
            wx.login({
                success: ({code}) => {
                    const vm = this.pageVm();
                    if (!code || !vm.$core) { this.fail(); return; }
                    vm.$core.post({
                        url:'xilujob.user/wxphone_login', loading:false, timeout:12000,
                        data:{code,phone_code:phoneCode},
                        success: ({data}) => this.completeLogin(data, vm),
                        fail: result => { this.fail(result && result.msg); return false; },
                    });
                },
                fail: () => this.fail(),
            });
        },
        completeLogin(data, vm) {
            if (!data || !data.userinfo || !data.userinfo.token) { this.fail(); return; }
            const setup = data.profile_setup || {};
            const user = data.userinfo;
            vm.$core.setCache('wx_account',data.third);
            const finish = () => {
                this.storeUser(user, vm);
                const needsProfile = Boolean(setup.nickname || setup.avatar);
                if (!needsProfile) {
                    const resume = this.afterLogin;
                    this.afterLogin = null;
                    this.setData({busy:false,visible:false}, () => { if (resume) resume(); });
                    return;
                }
                this.setData({busy:false,setup:true,visible:true,needNickname:Boolean(setup.nickname),needAvatar:Boolean(setup.avatar)});
            };
            if (!setup.resume_avatar) { finish(); return; }
            const api = getApp().globalData.apiBaseUri;
            const base = api.endsWith('/') ? api.slice(0, -1) : api;
            wx.downloadFile({url:base + '/' + setup.resume_avatar, header:{token:user.token},
                success: result => { if (result.statusCode === 200) user.avatar = result.tempFilePath; },
                complete: finish,
            });
        },
        storeUser(user, vm) {
            vm.$core.setUserinfo(user);
            const app = getApp();
            app.globalData.userinfo = user;
            if (vm.$chatIM) vm.$chatIM.connectSocket();
            vm.$core.notifyLogin(user);
        },
        changeNickname(event) {
            this.setData({nickname:String(event.detail.value || '').slice(0,50)});
        },
        chooseAvatar(event) {
            if (event.detail.avatarUrl) this.setData({avatar:event.detail.avatarUrl});
        },
        saveProfile() {
            if (this.data.busy) return;
            const vm = this.pageVm();
            const user = vm.$core.getUserinfo();
            if (!user) { this.fail('登录已过期，请重新登录。'); return; }
            const nickname = this.data.nickname.trim() || user.nickname || '职达求职者';
            if (!this.data.nickname.trim() && !this.data.avatar) { this.close(); return; }
            this.setData({busy:true,error:''});
            const save = avatar => vm.$core.post({
                url:'xilujob.user/profile',loading:false,data:avatar ? {nickname,avatar} : {nickname},
                success: ({data}) => {
                    this.storeUser(Object.assign({},user,data.profile),vm);
                    this.setData({busy:false}, () => this.close());
                },
                fail: result => { this.fail(result && result.msg); return false; },
            });
            if (this.data.avatar) {
                vm.$core.uploadFile({filePath:this.data.avatar,
                    success: result => result.data && result.data.url ? save(result.data.url) : this.fail('头像上传失败。'),
                    fail: () => this.fail('头像上传失败。'),
                });
            } else save('');
        },
    },
});
