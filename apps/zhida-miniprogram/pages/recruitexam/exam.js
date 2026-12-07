// #ifdef MP-WEIXIN
import {examBarColor} from '../../components/exam-header/menu.js';
// #endif
// #ifdef H5
import {webRequest, webSession, webLogin, webCsrf} from './wechat.h5.js';
import {desktopExamDevice} from './device.h5.js';
// #endif
export default {
    data() { return {
        // 原生复选框和导出画布需要具体色值，使用与顶栏相同的取样色。
        // #ifdef MP-WEIXIN
        examPrimaryColor:examBarColor,
        // #endif
        // #ifndef MP-WEIXIN
        examPrimaryColor:'',
        // #endif
        examWebUser: 0, examWebConfigured: null, examDesktop:false,examAccess:false,examAccountName:''}; },
    onLoad() { this.updateExamDevice();this.requireExamLogin(); },
    onShow() {
        // #ifdef H5
        if (this.examAccess) this.loadExamAccountName();
        // #endif
    },
    onResize() { this.updateExamDevice(); },
    mounted(){
        // #ifdef H5
        this._examResize=()=>this.updateExamDevice();window.addEventListener('resize',this._examResize);this.updateExamDevice();
        // #endif
    },
    beforeDestroy(){
        // #ifdef H5
        if(this._examResize)window.removeEventListener('resize',this._examResize);
        // #endif
    },
    watch: {
        examAccess(allowed) {
            // 先完成登录校验，避免姓名查询抢在登录跳转前发出请求。
            if (allowed) this.loadExamAccountName();
            else this.examAccountName = '';
        }
    },
    methods: {
        loadExamAccountName() {
            // #ifdef H5
            webRequest('exam/account').then(data => {
                if (this.examAccess) this.examAccountName = data.name || data.real_name || '';
            }).catch(() => {});
            // #endif
        },
        async requireExamLogin(){
            // #ifdef H5
            try{const s=await webSession();if(s.user_id){this.examWebUser=s.user_id;this.examAccess=true;return true;}}catch(e){}
            this.examAccess=false;uni.reLaunch({url:'/pages/recruitexam/login'});return false;
            // #endif
            // #ifdef MP-WEIXIN
            const user = this.$core.getUserinfo();
            this.examAccess = Boolean(user && user.token);
            if (!this.examAccess) {
                const pages = getCurrentPages();
                const page = pages[pages.length - 1];
                const query = Object.keys(page.options || {}).map(key =>
                    encodeURIComponent(key) + '=' + encodeURIComponent(page.options[key])).join('&');
                // 登录后重新载入，确保首次进入时所需的数据全部重新请求。
                this.$core.openLoginSheet(() => uni.redirectTo({url:'/' + page.route + (query ? '?' + query : '')}));
            }
            return this.examAccess;
            // #endif
        },
        updateExamDevice() {
            // #ifdef H5
            this.examDesktop=desktopExamDevice(window.innerWidth,navigator.userAgent,(navigator.userAgentData || {}).mobile,navigator.maxTouchPoints||0);
            // #endif
        },
        stageLabel(stage){return {submitted:'待资格初审',correction:'待补正',rejected:'初审未通过',qualified:'初审通过',waitlist:'候补/递补待复审',review:'资格复审',interview:'面试',medical:'体检',inspection:'考察',proposed:'拟聘公示',hired:'已聘用',withdrawn:'已撤回',disqualified:'已取消资格'}[stage]||stage;},
        async materialHeaders() {
            // #ifdef H5
            await webSession();
            return {'X-Exam-Web':'1', 'X-Exam-CSRF':webCsrf()};
            // #endif
            // #ifdef MP-WEIXIN
            const user = this.$core.getCache('userinfo') || {};
            return {token:user.token || ''};
            // #endif
        },
        async downloadNotice(file) {
            const failure = () => uni.showToast({title: '附件暂不可下载，请稍后重试', icon: 'none'});
            try {
                const header = await this.materialHeaders();
                // #ifdef H5
                const url = new URL(file.url, location.origin);
                if (url.origin !== location.origin) { failure(); return; }
                const response = await fetch(url, {credentials: 'same-origin', headers: header});
                if (!response.ok || !/^attachment\b/i.test(response.headers.get('content-disposition') || '')) {
                    failure();
                    return;
                }
                const link = document.createElement('a');
                link.href = URL.createObjectURL(await response.blob());
                link.download = file.name;
                link.click();
                setTimeout(() => URL.revokeObjectURL(link.href), 30000);
                // #endif
                // #ifdef MP-WEIXIN
                uni.downloadFile({
                    url: file.url,
                    header,
                    success: result => {
                        if (result.statusCode !== 200) { failure(); return; }
                        uni.openDocument({filePath: result.tempFilePath, fileType: file.extension, showMenu: true, fail: failure});
                    },
                    fail: failure,
                });
                // #endif
            } catch (_) {
                failure();
            }
        },
        uploadMaterial(examId, label, filePath, header) {
            return new Promise((resolve, reject) => {
                uni.uploadFile({
                    url:getApp({allowDefault:true}).globalData.apiBaseUri + '/recruitexam.exam/materials',
                    filePath, name:'file', formData:{id:examId,label}, header, withCredentials:true,
                    success(response) {
                        let body;
                        try { body = JSON.parse(response.data); } catch (_) {
                            reject(new Error('上传服务返回异常，请稍后重试'));
                            return;
                        }
                        if (Number(body.code) === 1) resolve(body.data);
                        else reject(new Error(body.msg || '服务器未接受该材料'));
                    },
                    fail:() => reject(new Error('请检查网络后重试'))
                });
            });
        },
        materialUrl(file, preview = false) {
            const base = getApp({allowDefault:true}).globalData.apiBaseUri + '/recruitexam.exam/attachment';
            return base + (base.includes('?') ? '&' : '?') + 'id=' + encodeURIComponent(file.id) + (preview ? '&preview=1' : '');
        },
        downloadMaterial(file){
            const url = this.materialUrl(file);
            // #ifdef H5
            window.open(url,'_blank','noopener');
            // #endif
            // #ifdef MP-WEIXIN
            const user=this.$core.getCache('userinfo')||{};
            uni.downloadFile({url,header:{token:user.token||''},success:r=>{if(r.statusCode!==200){uni.showToast({title:'材料下载失败',icon:'none'});return;}if(file.mime==='application/pdf')uni.openDocument({filePath:r.tempFilePath,fileType:'pdf',showMenu:true});else uni.previewImage({urls:[r.tempFilePath]});}});
            // #endif
        },
        async refreshExamWebSession() {
            // #ifdef H5
            try { const state = await webSession(); this.examWebUser = state.user_id || 0; this.examWebConfigured = state.configured; if(!state.user_id){this.examAccess=false;uni.reLaunch({url:'/pages/recruitexam/login'});} }
            catch (e) { this.examWebUser = 0; this.examWebConfigured = e.code === 4602 ? false : null; }
            // #endif
        },
        async examWechatLogout() {
            // #ifdef H5
            try { await webSession(); await webRequest('wechat/logout', {}, 'POST'); this.examWebUser = 0;this.examAccess=false;uni.reLaunch({url:'/pages/recruitexam/login'}); }
            catch (e) { uni.showToast({title: e.msg || '退出失败，请重试', icon: 'none'}); }
            // #endif
        },
        async examWechatLogin() {
            // #ifdef H5
            try { await webLogin(); } catch (e) { uni.showToast({title:e.msg || '微信登录暂不可用',icon:'none'}); }
            // #endif
        },
        call(action, data, success, method = 'get', failure) {
            // #ifdef H5
            (async () => {
                try {
                    if(!await this.requireExamLogin())return;
                    if (method.toLowerCase() !== 'get') await webSession();
                    const result = await webRequest('exam/' + action, data, method); success(result);
                } catch (e) {
                    if (e.code === 4601) uni.showModal({title:'招考微信登录',content:'登录后可报名和查询本人招考资料',confirmText:'微信登录',success:r=>{if(r.confirm)this.examWechatLogin();}});
                    else uni.showToast({title:e.msg || '招考服务暂不可用',icon:'none'});
                    if (failure) failure(e);
                }
            })();
            return;
            // #endif
            if (!this.examAccess) return;
            this.$core[method]({
                url: 'recruitexam.exam/' + action,
                data,
                success: response => success(response.data),
                fail: () => { if (failure) failure(); }
            });
        },
        formatDate(seconds) {
            const date = new Date(seconds * 1000);
            const pad = value => String(value).padStart(2, '0');
            return date.getFullYear() + '-' + pad(date.getMonth()+1) + '-' + pad(date.getDate()) + ' ' + pad(date.getHours()) + ':' + pad(date.getMinutes());
        },
        stateLabel(state) {
            return {pending:'待审核',approved:'已通过',rejected:'未通过',scored:'成绩已发布',hired:'已录用'}[state] || state;
        }
    }
};
