define(['jquery','bootstrap','backend'],function($,undefined,Backend){
 function alertResult(text,ok,next){Layer.alert($('<div>').text(text).html(),{title:ok?'操作成功':'操作未完成',icon:ok?1:2,btn:['确定']},function(i){Layer.close(i);if(next)next();});}
 function post(data, done, onFailure) {
     $.ajax({url: location.href, type: 'POST', data: data, processData: false, contentType: false, dataType: 'json'})
         .done(function (result) {
             if (result.data && result.data.__token__) {
                 $('input[name="__token__"]').each(function () {
                     this.defaultValue = this.value = result.data.__token__;
                 });
             }
             done(result);
         })
         .fail(function () {
             var message = '请求未完成，请重试';
             if (onFailure) onFailure(message);
             else alertResult(message, false);
         })
         .always(function () { $('.unit-page button, #unit-upload [type=file]').prop('disabled', false); });
 }

 function bindEditor() {
     var dialog = document.getElementById('unit-dialog');
     if (!dialog) return;

     var editor = document.getElementById('unit-editor');
     var upload = document.getElementById('unit-upload');
     var openButton = document.getElementById('unit-create');
     var editorStatus = $('#unit-editor-status');
     var uploadStatus = $('#unit-upload-status');
     var editing = Boolean(editor.elements.id.value);

     function listUrl(hash) {
         var url = new URL(location.href);
         url.searchParams.delete('id');
         url.hash = hash;
         return url;
     }

     function showDialog() {
         if (!dialog.open) dialog.showModal();
         editor.elements.name.focus();
     }

     async function closeDialog() {
         if (openButton.disabled || !dialog.open) return;
         if (window.AdminNavigation?.dirty() && window.AdminConfirm
             && !await window.AdminConfirm.ask('放弃尚未保存的单位信息？', {title: '关闭编辑窗口'})) return;
         // 新增时未提交的附件只与当前草稿关联。已有单位上成功上传的附件已保存，继续保留。
         editor.querySelectorAll('[name="attachment_ids[]"]').forEach(function (field) { field.remove(); });
         $('#unit-files [data-pending]').remove();
         editor.reset();
         upload.reset();
         editorStatus.prop('hidden', true).text('');
         uploadStatus.text('');
         window.AdminNavigation?.remember(editor);
         window.AdminNavigation?.remember(upload);
         dialog.close();
         openButton.focus();
     }

     openButton.addEventListener('click', function () {
         if (editing) location.assign(listUrl('unit-create').href);
         else showDialog();
     });
     $(dialog).on('click', '.js-unit-close', closeDialog);
     dialog.addEventListener('cancel', function (event) {
         event.preventDefault();
         closeDialog();
     });

     $(editor).on('submit', function (event) {
         event.preventDefault();
         if (openButton.disabled) return;
         var data = new FormData(editor);
         editorStatus.prop('hidden', true).text('');
         $('.unit-page button, #unit-upload [type=file]').prop('disabled', true);
         function showError(message) { editorStatus.text(message).prop('hidden', false); }
         post(data, function (result) {
             if (result.code !== 1) {
                 showError(result.msg || '保存未完成');
                 return;
             }
             window.AdminNavigation?.remember(editor);
             window.AdminNavigation?.remember(upload);
             // 新建时仅改变片段不会重新请求列表，先更新地址再显式刷新。
             history.replaceState(history.state, '', listUrl('unit-saved').href);
             location.reload();
         }, showError);
     });

     $(upload).on('change', '[type=file]', function () {
         if (!this.files.length || openButton.disabled) return;
         var data = new FormData(upload);
         uploadStatus.text('正在上传并识别…');
         $('.unit-page button, #unit-upload [type=file]').prop('disabled', true);
         post(data, function (result) {
             uploadStatus.text(result.msg || '');
             if (result.code !== 1) return;
             Object.keys(result.data.draft || {}).forEach(function (key) {
                 var field = editor.elements.namedItem(key);
                 if (field) field.value = result.data.draft[key];
             });
             var id = result.data.attachment_id;
             var attachment = $('<p>').text(result.data.name + ' ');
             if (!editing) {
                 $('<input>', {type: 'hidden', name: 'attachment_ids[]', value: id}).appendTo(editor);
                 attachment.attr('data-pending', '');
             }
             $('<a>', {text: '预览', class: 'btn btn-default', target: '_blank', rel: 'noopener',
                 href: Backend.api.fixurl('laborarchive.person/file?id=' + id + '&preview=1')}).appendTo(attachment);
             $('<a>', {text: '下载', class: 'btn btn-default',
                 href: Backend.api.fixurl('laborarchive.person/file?id=' + id)}).appendTo(attachment);
             if ($('#unit-files').attr('data-can-file') !== '1') attachment.find('a').remove();
             $('#unit-files').append(attachment);
         }, function (message) { uploadStatus.text(message); });
     });

     if (location.hash === '#unit-saved') {
         $('#unit-list-status').text('合作单位已保存').prop('hidden', false);
         history.replaceState(history.state, '', listUrl('').href);
     } else if (location.hash === '#unit-create') {
         history.replaceState(history.state, '', listUrl('').href);
         showDialog();
     } else if (editing) {
         showDialog();
     }
 }
 return {index:function(){
 $('#unit-check-all').on('change',function(){$('#unit-batch input[name="ids[]"]').prop('checked',this.checked);});
 bindEditor();
 $('.unit-batch-action').on('click',function(){var action=$(this).data('action');if(!$('#unit-batch input[name="ids[]"]:checked').length){alertResult('请先选择合作单位',false);return;}var message=action==='delete'?'永久删除所选单位及合同？删除后无法恢复。':action==='trash'?'将所选单位移入回收站？可在回收站恢复。':'恢复所选合作单位？';Layer.confirm(message,{btn:['确定','取消']},function(i){Layer.close(i);var data=new FormData($('#unit-batch')[0]);data.append('action',action);if(action==='delete')data.append('confirmation','确认永久删除');$('.unit-page button').prop('disabled',true);post(data,function(r){alertResult(r.msg,r.code===1,r.code===1?function(){location.reload();}:null);});});});
 $('#unit-batch').on('submit',function(e){if(!$('#unit-batch input[name="ids[]"]:checked').length){e.preventDefault();alertResult('请先选择合作单位',false);}});
 }};
});
