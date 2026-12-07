<template>
  <view v-if="examAccess" class="exam-page application-page" :class="{'exam-desktop':examDesktop}">
    <exam-header :desktop="examDesktop" :account-name="examAccountName" @logout="examWechatLogout" inset align-content active="apply"/>
    <view v-if="record" class="application-shell">
      <view class="application-card">
        <view class="application-title">{{ record.title }}</view>
        <view class="application-hint">可先保存草稿。提交后进入资格审核，退回补正时可修改。</view>
        <view v-if="record.policy" class="application-hint">{{ record.policy.fee_cents > 0 ? '初审通过后需缴费 ' + record.policy.fee_cents / 100 + ' 元' : '本场报名免费' }}。{{ record.policy.materials }}</view>
      </view>
      <view class="application-card">
        <view class="application-heading">报名信息</view>
        <view class="application-field application-position">
          <label for="apply-position">报考岗位 <text class="required-mark" aria-hidden="true">*</text></label>
          <view v-if="savedPositionName || positionOptions.length === 1" id="apply-position" class="position-readonly">
            {{ savedPositionName || positionOptions[0].name }}
          </view>
          <picker v-else id="apply-position" :range="positionOptions" range-key="name" :value="Math.max(0, positionIndex)"
            :disabled="!record.can_apply" @change="choosePosition">
            <button class="position-picker" type="default" :disabled="!record.can_apply">
              <text>{{ positionIndex >= 0 ? positionOptions[positionIndex].name : '请选择报考岗位' }}</text><text aria-hidden="true">⌄</text>
            </button>
          </picker>
        </view>
        <view class="field-grid">
          <view v-for="field in fields" :key="field.key" class="application-field">
            <label :for="'apply-'+field.key">{{ field.label }} <text class="required-mark" aria-hidden="true">*</text></label>
            <input v-if="field.key === 'school'" id="apply-school" class="apply-form-input" aria-required="true" v-model="form.school" :disabled="!record.can_apply"
              :maxlength="field.max" placeholder="输入学校名称进行联想" @input="onSchoolInput"
              @focus="showSchoolSearch" @blur="delaySchoolClose"/>
            <input v-else :id="'apply-'+field.key" class="apply-form-input" aria-required="true" v-model="form[field.key]" :disabled="!record.can_apply"
              :maxlength="field.max" :type="field.key === 'phone' ? 'number' : 'text'" :placeholder="'请输入'+field.label"/>
            <picker v-if="previousChoices[field.key] && previousChoices[field.key].length" :range="previousChoices[field.key]"
              :disabled="!record.can_apply" @change="selectPreviousChoice(field.key, $event)">
              <button type="default" class="application-history" :disabled="!record.can_apply"
                :aria-label="'从历史报名选择'+field.label">从历史报名选择</button>
            </picker>
            <view v-if="field.key === 'school' && schoolOpen" class="school-suggestions">
              <text v-if="schoolSearching" class="school-state" role="status">正在查找学校…</text>
              <button v-for="school in schoolOptions" :key="school.code" class="school-option"
                @tap="pickSchool(school.name)" @focus="keepSchoolOpen" @blur="delaySchoolClose">{{ school.name }}</button>
              <text v-if="!schoolSearching && !schoolOptions.length" class="school-state" role="status">{{ schoolMessage }}</text>
              <button v-if="!schoolSearching && form.school.trim()" class="school-option school-typed"
                @tap="useTypedSchool" @focus="keepSchoolOpen" @blur="delaySchoolClose">使用输入的学校名称</button>
            </view>
          </view>
        </view>
      </view>
      <view class="application-card">
        <view class="materials-heading">
          <view>
            <view class="application-heading">报名材料</view>
            <view class="application-hint">支持 JPG、PNG 和 PDF，每份不超过 5 MB，每场最多 12 份。</view>
          </view>
          <button v-if="record.can_apply" class="application-button secondary" :disabled="busy || uploading || materials.length + queue.length >= 12" @tap="selectFiles">＋ 选择材料</button>
        </view>
        <scroll-view v-if="materials.length || queue.length" scroll-x class="material-strip" aria-label="报名材料列表">
          <view class="material-list">
            <view v-for="file in materials" :key="file.id" class="material-card">
              <button class="material-preview" :aria-label="(isPhoto(file) ? '查看图片 ' : '下载 PDF ') + file.original_name" @tap="openMaterial(file)">
                <image v-if="photoSource(file)" class="material-preview-image" :src="photoSource(file)" mode="aspectFill"
                  lazy-load @error="onThumbnailError(file.id)"/>
                <text v-else class="material-placeholder">{{ isPhoto(file) ? '图片' : 'PDF' }}</text>
              </button>
              <view class="material-meta"><text class="file-name">{{ file.original_name }}</text><text class="material-caption">{{ file.label }} · 已上传</text></view>
            </view>
            <view v-for="file in queue" :key="file.key" class="material-card material-card-queued">
              <view class="material-preview">
                <image v-if="isPhoto(file)" class="material-preview-image" :src="file.path" mode="aspectFill"/>
                <text v-else class="material-placeholder">PDF</text>
              </view>
              <view class="material-meta">
                <text class="file-name">{{ file.name }}</text>
                <picker :range="materialTypes" :value="file.type" :disabled="uploading" @change="file.type = Number($event.detail.value)">
                  <view class="material-select">{{ materialTypes[file.type] }} <text>⌄</text></view>
                </picker>
                <view v-if="file.error" class="material-error">{{ file.error }}</view>
                <button class="material-remove" :disabled="uploading" @tap="removeQueued(file.key)">移除待上传材料</button>
              </view>
            </view>
          </view>
        </scroll-view>
        <view v-else class="material-empty">暂无报名材料</view>
        <button v-if="queue.length" class="application-button primary" :loading="uploading" :disabled="uploading || busy || !record.can_apply" @tap="uploadQueued">{{ uploading ? '正在上传' : '上传材料（' + queue.length + '）' }}</button>
        <view v-if="uploadNotice" class="upload-notice" :class="{ 'material-error': uploadFailed }" role="status">{{ uploadNotice }}</view>
      </view>
      <view class="application-card">
        <checkbox-group @change="accepted = $event.detail.value.includes('accepted')">
          <label class="application-consent"><checkbox value="accepted" :checked="accepted" :color="examPrimaryColor || '#007aff'"/>我已阅读报名须知并承诺信息真实</label>
        </checkbox-group>
        <view class="application-actions">
          <button class="application-button secondary" :disabled="busy || uploading || !record.can_apply" @tap="saveDraft">保存草稿</button>
          <button class="application-button primary" :loading="busy" :disabled="busy || uploading || queue.length > 0 || !record.can_apply || !accepted || !hasPosition" @tap="submit">确认并提交报名</button>
        </view>
        <view v-if="queue.length" class="application-hint">请上传或移除待传材料后提交报名。</view>
      </view>
    </view>
  </view>
</template>
<script>
import exam from './exam.js';

export default {
  mixins: [exam],
  data() {
    return {
      record: null, busy: false, accepted: false, materials: [], queue: [], fileKey: 0,
      selectedPositionId: null, savedPositionName: '', previousChoices: {},
      uploading: false, uploadNotice: '', uploadFailed: false, thumbnails: {}, thumbnailErrors: {},
      schoolOpen: false, schoolSearching: false, schoolOptions: [], schoolMessage: '',
      materialTypes: ['学历证明', '学位证书', '荣誉证书', '工作经验证明报告', '职业资格证书', '职称证书', '身份证明', '其他证明材料'],
      form: {name:'', phone:'', education:'', school:'', major:'', region:''},
      fields: [{key:'name',label:'姓名',max:50},{key:'phone',label:'联系电话',max:11},{key:'education',label:'最高学历',max:50},{key:'school',label:'毕业学校',max:100},{key:'major',label:'专业',max:100},{key:'region',label:'报考地区',max:100}]
    };
  },
  computed: {
    positionOptions() {
      return this.record ? this.record.positions || [{id:0, name:this.record.position}] : [];
    },
    positionIndex() {
      return this.positionOptions.findIndex(position => position.id === this.selectedPositionId);
    },
    hasPosition() {
      return Boolean(this.savedPositionName) || this.positionIndex >= 0;
    }
  },
  onLoad(q) {
    this.call('detail', {id:q.id}, detail => {
      this.record = {...detail, can_apply:false};
      this.call('draft', {id:q.id, prefill:1}, saved => {
        this.record.can_apply = saved.can_edit;
        if (saved.application) this.savedPositionName = saved.application.position_name || detail.position;
        const {position_id, ...fields} = saved.draft || {};
        this.form = {...this.form, ...saved.prefill, ...fields};
        this.previousChoices = saved.previous_choices || {};
        if (position_id != null) this.selectedPositionId = Number(position_id);
        if (this.positionOptions.length === 1) this.selectedPositionId = this.positionOptions[0].id;
        this.loadMaterials();
      });
    });
  },
  onUnload() {
    clearTimeout(this.schoolTimer);
    clearTimeout(this.schoolClose);
    this.schoolRevision = (this.schoolRevision || 0) + 1;
  },
  methods: {
    selectPreviousChoice(key, event) {
      const value = this.previousChoices[key][Number(event.detail.value)];
      if (value) this.form[key] = value;
    },
    choosePosition(event) {
      const option = this.positionOptions[Number(event.detail.value)];
      if (option) this.selectedPositionId = option.id;
    },
    onSchoolInput(event) {
      const value = String(event.detail.value || '');
      this.form.school = value;
      this.searchSchools(value);
    },
    showSchoolSearch() {
      this.keepSchoolOpen();
      if (this.form.school.trim()) this.searchSchools(this.form.school);
    },
    keepSchoolOpen() {
      clearTimeout(this.schoolClose);
    },
    delaySchoolClose() {
      this.keepSchoolOpen();
      this.schoolClose = setTimeout(() => { this.schoolOpen = false; }, 180);
    },
    pickSchool(value) {
      this.keepSchoolOpen();
      clearTimeout(this.schoolTimer);
      this.schoolRevision = (this.schoolRevision || 0) + 1;
      this.form.school = value;
      this.schoolOpen = false;
    },
    useTypedSchool() {
      this.pickSchool(this.form.school.trim());
    },
    onThumbnailError(id) {
      this.$set(this.thumbnailErrors, id, true);
    },
    searchSchools(value) {
      clearTimeout(this.schoolTimer);
      this.keepSchoolOpen();
      const keyword = value.trim();
      const revision = this.schoolRevision = (this.schoolRevision || 0) + 1;
      this.schoolOptions = [];
      this.schoolOpen = Boolean(keyword);
      this.schoolSearching = Boolean(keyword);
      if (!keyword) return;
      this.schoolTimer = setTimeout(() => {
        this.call('schools', {keyword}, choices => {
          if (revision !== this.schoolRevision) return;
          this.schoolOptions = choices;
          this.schoolSearching = false;
          this.schoolMessage = '学校库中暂无匹配，可使用输入的全称。';
        }, 'get', () => {
          if (revision !== this.schoolRevision) return;
          this.schoolSearching = false;
          this.schoolMessage = '学校联想暂不可用，可使用输入的全称。';
        });
      }, 250);
    },
    isPhoto(file) {
      return /^image\/(?:jpeg|png)$/.test(file.mime || '') ||
        (!file.mime && /\.(?:jpe?g|png)$/i.test(file.original_name || file.name || file.path));
    },
    photoSource(file) {
      if (!this.isPhoto(file) || this.thumbnailErrors[file.id]) return '';
      // #ifdef H5
      return this.materialUrl(file, true);
      // #endif
      // #ifdef MP-WEIXIN
      return this.thumbnails[file.id] || '';
      // #endif
    },
    openMaterial(file) {
      if (!this.isPhoto(file)) {
        this.downloadMaterial(file);
        return;
      }
      // #ifdef H5
      const url = this.materialUrl(file, true);
      uni.previewImage({urls: [url], current: url});
      // #endif
      // #ifdef MP-WEIXIN
      const path = this.photoSource(file);
      if (path) uni.previewImage({urls: [path], current: path});
      else this.downloadMaterial(file);
      // #endif
    },
    loadMaterials() {
      this.call('materials', {id:this.record.id}, rows => {
        this.materials = rows;
        // #ifdef MP-WEIXIN
        const token = (this.$core.getCache('userinfo') || {}).token || '';
        rows.filter(file => this.isPhoto(file) && !this.thumbnails[file.id]).forEach(file => {
          uni.downloadFile({url: this.materialUrl(file, true), header: {token}, success: response => {
            if (response.statusCode === 200) this.$set(this.thumbnails, file.id, response.tempFilePath);
          }});
        });
        // #endif
      });
    },
    selectFiles() {
      const count = 12 - this.materials.length - this.queue.length;
      if (count <= 0) return;
      const success = result => {
        const files = result.tempFiles || [];
        let rejected = 0;
        files.slice(0, count).forEach(file => {
          const path = file.path || file.tempFilePath;
          const name = file.name || (path && path.split('/').pop()) || '报名材料';
          if (!path || file.size > 5 * 1024 * 1024 || (file.name && !/\.(jpe?g|png|pdf)$/i.test(file.name))) {
            rejected++;
            return;
          }
          this.queue.push({key:-(++this.fileKey), path, name, type:0, error:''});
        });
        this.uploadFailed = Boolean(rejected);
        this.uploadNotice = rejected ? rejected + ' 份材料格式不支持或超过 5 MB' : '';
      };
      // #ifdef H5
      uni.chooseFile({count, extension:['.jpg','.jpeg','.png','.pdf'], success});
      // #endif
      // #ifdef MP-WEIXIN
      uni.chooseMessageFile({count:Math.min(count, 10), type:'file', extension:['jpg','jpeg','png','pdf'], success});
      // #endif
    },
    removeQueued(key) {
      this.queue = this.queue.filter(file => file.key !== key);
    },
    async uploadQueued() {
      if (this.uploading || this.busy || !this.record.can_apply || !this.queue.length) return;
      this.uploading = true;
      this.uploadNotice = '';
      let uploaded = 0;
      let failed = 0;
      const files = this.queue.slice();
      try {
        const headers = await this.materialHeaders();
        for (const file of files) {
          file.error = '';
          try {
            const saved = await this.uploadMaterial(this.record.id, this.materialTypes[file.type], file.path, headers);
            if (saved && saved.id) {
              this.materials.unshift({id:saved.id, label:this.materialTypes[file.type], original_name:file.name, mime:/\.pdf$/i.test(file.name) ? 'application/pdf' : ''});
              // #ifdef MP-WEIXIN
              if (this.isPhoto(file)) this.$set(this.thumbnails, saved.id, file.path);
              // #endif
            }
            uploaded++;
            this.removeQueued(file.key);
          } catch (error) {
            file.error = '上传失败：' + error.message;
            failed++;
          }
        }
        this.uploadFailed = failed > 0;
        this.uploadNotice = '上传成功 ' + uploaded + ' 份' + (failed ? '，失败 ' + failed + ' 份。可重试失败材料。' : '。');
        if (uploaded) this.loadMaterials();
      } catch (error) {
        this.uploadFailed = true;
        this.uploadNotice = error.msg || error.message || '登录已失效，请重新登录';
      } finally {
        this.uploading = false;
      }
    },
    saveDraft() {
      if (this.busy || this.uploading || !this.record.can_apply) return;
      this.busy = true;
      this.call('draft', {...this.form,id:this.record.id,position_id:this.selectedPositionId || 0}, () => {
        this.busy = false;
        uni.showToast({title:'草稿已保存'});
      }, 'post', () => this.busy = false);
    },
    submit() {
      if (this.busy || this.uploading || this.queue.length || !this.record.can_apply) return;
      if (!this.hasPosition) {
        uni.showToast({title:'请选择报考岗位', icon:'none'});
        return;
      }
      const missing = this.fields.find(field => !String(this.form[field.key] || '').trim());
      if (missing) {
        uni.showToast({title:'请填写'+missing.label, icon:'none'});
        return;
      }
      if (!/^1[3-9]\d{9}$/.test(String(this.form.phone || '').trim())) {
        uni.showToast({title:'请输入有效手机号', icon:'none'});
        return;
      }
      if (!this.accepted) return;
      this.busy = true;
      this.call('apply', {...this.form,id:this.record.id,position_id:this.selectedPositionId || 0,accepted:1}, () => {
        this.busy = false;
        uni.redirectTo({url:'/pages/recruitexam/mine'});
      }, 'post', () => this.busy = false);
    }
  }
};
</script>
<style scoped src="./exam.css"></style>
<style scoped src="./apply.css"></style>
<style scoped>
.required-mark { color:#a72130; }
.application-history {
  display:inline-flex; align-items:center; min-height:32px; margin:4px 0 0; padding:0 6px;
  border:0; background:transparent; color:var(--exam-blue,#145db4); font:inherit; font-size:13px; line-height:1.4;
}
.application-history::after { border:0; }
.application-history:focus-visible { outline:2px solid var(--exam-blue,#397cdf); outline-offset:2px; }

/* 将「输入框1」的编辑区外观应用到报名信息的单行字段。 */
.field-grid .application-field .apply-form-input {
  display: block;
  box-sizing: border-box;
  width: 100%;
  min-width: 0;
  height: 54px;
  padding: 0 14px;
  border: 1px solid #ccd9ea;
  border-radius: 12px;
  background: #fff;
  color: var(--exam-blue,#172b49);
  font-family: inherit;
  font-size: 16px;
  transition: border-color .16s ease, box-shadow .16s ease;
}

.field-grid .application-field .apply-form-input:focus-within {
  outline: 0;
  border-color: var(--exam-blue,#397cdf);
  box-shadow: 0 0 0 2px #e3efff;
}

/* #ifdef H5 */
.field-grid .apply-form-input::placeholder,
.field-grid .apply-form-input ::v-deep .uni-input-placeholder {
  color: #647792;
  opacity: 1;
}
/* #endif */
</style>
<!-- #ifdef H5 -->
<style src="../../static/recruitexam-fields.css"></style>
<!-- #endif -->
