document.addEventListener('DOMContentLoaded',()=>{
  const sidebar=document.querySelector('.sidebar');
  const mobileNavigation=window.matchMedia('(max-width: 760px)');
  const adminSectionLinks=document.querySelectorAll('.side-nav a[href^="admin.php#"]');
  const syncAdminSectionNavigation=()=>{
    const activeSection=window.location.hash.slice(1)||'overview';
    adminSectionLinks.forEach(link=>{
      const active=link.getAttribute('href').endsWith(`#${activeSection}`);
      link.classList.toggle('active',active);
      link.setAttribute('aria-current',active?'page':'false');
    });
  };
  if(adminSectionLinks.length){
    syncAdminSectionNavigation();
    window.addEventListener('hashchange',syncAdminSectionNavigation);
  }
  const savedTheme=document.documentElement.dataset.savedTheme||localStorage.getItem('student-collab-theme');
  document.documentElement.dataset.theme=savedTheme==='light'?'light':'dark';
  localStorage.setItem('student-collab-theme',document.documentElement.dataset.theme);
  if(!mobileNavigation.matches&&localStorage.getItem('student-collab-sidebar')==='collapsed'){
    document.body.classList.add('sidebar-collapsed');
  }
  const updateThemeButtons=theme=>{
    document.querySelectorAll('[data-theme-toggle]').forEach(button=>{
      const label=theme==='dark'?'Switch to light theme':'Switch to dark theme';
      button.setAttribute('aria-label',label);
      button.title=label;
      const icon=button.querySelector('i');
      if(icon) icon.className=`fa-solid ${theme==='dark'?'fa-sun':'fa-moon'}`;
    });
  };
  updateThemeButtons(document.documentElement.dataset.theme);
  document.querySelectorAll('[data-confirm]').forEach(control=>{
    control.addEventListener('click',event=>{
      if(!window.confirm(control.dataset.confirm)) event.preventDefault();
    });
  });
  let validationErrorId=0;
  document.querySelectorAll('form').forEach(form=>{
    form.addEventListener('invalid',event=>{
      const field=event.target;
      if(!(field instanceof HTMLInputElement||field instanceof HTMLSelectElement||field instanceof HTMLTextAreaElement))return;
      event.preventDefault();
      let message=document.getElementById(field.dataset.validationErrorId||'');
      if(!message){
        message=document.createElement('small');
        message.id=`field-validation-error-${++validationErrorId}`;
        message.className='field-validation-error';
        message.setAttribute('role','alert');
        field.insertAdjacentElement('afterend',message);
        field.dataset.validationErrorId=message.id;
      }
      message.textContent=field.validity.valueMissing?'Please complete this required field.':field.validationMessage;
      field.setAttribute('aria-invalid','true');
      const describedBy=(field.getAttribute('aria-describedby')||'').split(/\s+/).filter(Boolean);
      if(!describedBy.includes(message.id))describedBy.push(message.id);
      field.setAttribute('aria-describedby',describedBy.join(' '));
    },true);
    const clearFieldError=event=>{
      const field=event.target;
      if(!(field instanceof HTMLInputElement||field instanceof HTMLSelectElement||field instanceof HTMLTextAreaElement)||!field.validity.valid)return;
      const messageId=field.dataset.validationErrorId;
      if(!messageId)return;
      document.getElementById(messageId)?.remove();
      delete field.dataset.validationErrorId;
      field.removeAttribute('aria-invalid');
      const describedBy=(field.getAttribute('aria-describedby')||'').split(/\s+/).filter(id=>id&&id!==messageId);
      if(describedBy.length)field.setAttribute('aria-describedby',describedBy.join(' '));
      else field.removeAttribute('aria-describedby');
    };
    form.addEventListener('input',clearFieldError,true);
    form.addEventListener('change',clearFieldError,true);
  });
  document.querySelectorAll('input[type="password"]').forEach(input=>{
    const wrapper=document.createElement('span');
    wrapper.className='password-input-wrap';
    input.parentNode.insertBefore(wrapper,input);
    wrapper.appendChild(input);
    const toggle=document.createElement('button');
    toggle.type='button';
    toggle.className='password-visibility-toggle';
    toggle.setAttribute('aria-label','Show password');
    toggle.setAttribute('aria-pressed','false');
    toggle.title='Show password';
    const icon=document.createElement('i');
    icon.className='fa-solid fa-eye';
    icon.setAttribute('aria-hidden','true');
    toggle.appendChild(icon);
    toggle.addEventListener('click',()=>{
      const visible=input.type==='password';
      input.type=visible?'text':'password';
      toggle.setAttribute('aria-label',visible?'Hide password':'Show password');
      toggle.setAttribute('aria-pressed',String(visible));
      toggle.title=visible?'Hide password':'Show password';
      icon.className=`fa-solid ${visible?'fa-eye-slash':'fa-eye'}`;
    });
    wrapper.appendChild(toggle);
  });
  const updateMenuButtons=expanded=>{
    document.querySelectorAll('.menu-toggle').forEach(button=>button.setAttribute('aria-expanded',String(expanded)));
  };
  const initiallyExpanded=mobileNavigation.matches
    ?false
    :window.matchMedia('(max-width: 1100px)').matches
      ?document.body.classList.contains('sidebar-expanded')
      :!document.body.classList.contains('sidebar-collapsed');
  updateMenuButtons(initiallyExpanded);
  const closeMobileNavigation=()=>{
    sidebar?.classList.remove('open');
    document.body.classList.remove('sidebar-mobile-open');
    updateMenuButtons(false);
  };
  document.querySelectorAll('.menu-toggle').forEach(button=>button.addEventListener('click',()=>{
    if(mobileNavigation.matches){
      const willOpen=!sidebar?.classList.contains('open');
      sidebar?.classList.toggle('open',willOpen);
      document.body.classList.toggle('sidebar-mobile-open',willOpen);
      updateMenuButtons(willOpen);
      return;
    }
    if(window.matchMedia('(max-width: 1100px)').matches){
      document.body.classList.toggle('sidebar-expanded');
      updateMenuButtons(document.body.classList.contains('sidebar-expanded'));
      return;
    }
    document.body.classList.toggle('sidebar-collapsed');
    const collapsed=document.body.classList.contains('sidebar-collapsed');
    localStorage.setItem('student-collab-sidebar',collapsed?'collapsed':'expanded');
    updateMenuButtons(!collapsed);
  }));
  mobileNavigation.addEventListener('change',event=>{
    closeMobileNavigation();
    document.body.classList.remove('sidebar-expanded');
    if(event.matches){
      document.body.classList.remove('sidebar-collapsed');
    }else if(localStorage.getItem('student-collab-sidebar')==='collapsed'){
      document.body.classList.add('sidebar-collapsed');
    }
    if(!event.matches) updateMenuButtons(!document.body.classList.contains('sidebar-collapsed'));
  });
  document.querySelectorAll('[data-theme-toggle]').forEach(button=>button.addEventListener('click',()=>{
    const theme=document.documentElement.dataset.theme==='dark'?'light':'dark';
    document.documentElement.dataset.theme=theme;
    localStorage.setItem('student-collab-theme',theme);
    updateThemeButtons(theme);
    const preference=new FormData();
    preference.set('theme',theme);
    preference.set('csrf_token',document.querySelector('meta[name="csrf-token"]')?.content||'');
    fetch('actions/preferences.php',{method:'POST',body:preference,credentials:'same-origin'})
      .then(response=>response.ok?response.json():Promise.reject(new Error('Theme preference could not be saved.')))
      .then(result=>{if(!result.ok)throw new Error(result.error||'Theme preference could not be saved.');})
      .catch(error=>window.alert(`${error.message} Your theme is still saved on this device.`));
  }));
  document.querySelectorAll('[data-popover-toggle]').forEach(button=>button.addEventListener('click',()=>{
    const target=document.getElementById(button.dataset.popoverToggle);
    if(!target)return;
    const open=target.hidden;
    document.querySelectorAll('.topbar-popover').forEach(popover=>{popover.hidden=true;});
    document.querySelectorAll('[data-popover-toggle]').forEach(trigger=>trigger.setAttribute('aria-expanded','false'));
    target.hidden=!open;
    button.setAttribute('aria-expanded',String(open));
  }));
  document.addEventListener('click',event=>{
    if(event.target===document.body&&document.body.classList.contains('sidebar-mobile-open'))closeMobileNavigation();
    if(!event.target.closest('.topbar-menu')){
      document.querySelectorAll('.topbar-popover').forEach(popover=>{popover.hidden=true;});
      document.querySelectorAll('[data-popover-toggle]').forEach(button=>button.setAttribute('aria-expanded','false'));
    }
  });
  document.addEventListener('keydown',event=>{
    if(event.key==='Escape'){
      closeMobileNavigation();
      document.querySelectorAll('.topbar-popover').forEach(popover=>{popover.hidden=true;});
      document.querySelectorAll('[data-popover-toggle]').forEach(button=>button.setAttribute('aria-expanded','false'));
    }
    if((event.ctrlKey||event.metaKey)&&event.key.toLowerCase()==='k'){
      const search=document.querySelector('.global-search input');
      if(search){event.preventDefault();search.focus();}
    }
  });
  document.querySelectorAll('[data-open-modal]').forEach(button=>button.addEventListener('click',()=>{
    document.getElementById(button.dataset.openModal)?.classList.add('open');
  }));
  document.querySelectorAll('[data-close-modal]').forEach(button=>button.addEventListener('click',()=>{
    button.closest('.modal')?.classList.remove('open');
  }));
  const idCardInput=document.getElementById('student-id-card');
  const idCardSelection=document.getElementById('id-card-selection');
  let selectedCardUrl='';
  const clearIdCardSelection=()=>{
    if(selectedCardUrl)URL.revokeObjectURL(selectedCardUrl);
    selectedCardUrl='';
    idCardInput.value='';
    idCardInput.setCustomValidity('');
    idCardInput.removeAttribute('aria-invalid');
    idCardSelection.replaceChildren();
    idCardSelection.classList.remove('upload-selection-invalid');
    idCardSelection.hidden=true;
  };
  idCardInput?.addEventListener('change',()=>{
    if(selectedCardUrl)URL.revokeObjectURL(selectedCardUrl);
    selectedCardUrl='';
    idCardSelection.replaceChildren();
    idCardSelection.classList.remove('upload-selection-invalid');
    const file=idCardInput.files?.[0];
    if(!file){
      idCardInput.setCustomValidity('');
      idCardInput.removeAttribute('aria-invalid');
      idCardSelection.hidden=true;
      return;
    }
    idCardSelection.hidden=false;
    const details=document.createElement('div');
    details.className='upload-file-details';
    const name=document.createElement('strong');
    name.textContent=file.name;
    const size=document.createElement('small');
    size.textContent=`${(file.size/1024/1024).toFixed(2)} MB selected`;
    details.append(name,size);
    const removeButton=document.createElement('button');
    removeButton.type='button';
    removeButton.className='upload-file-remove';
    removeButton.setAttribute('aria-label','Remove selected student ID card');
    removeButton.title='Remove selected file';
    const removeIcon=document.createElement('i');
    removeIcon.className='fa-solid fa-trash-can';
    removeIcon.setAttribute('aria-hidden','true');
    removeButton.append(removeIcon);
    removeButton.addEventListener('click',clearIdCardSelection);
    idCardSelection.append(details,removeButton);
    const extension=file.name.split('.').pop()?.toLowerCase();
    const allowedExtensions=['jpg','jpeg','png','pdf'];
    const allowedTypes=['image/jpeg','image/png','application/pdf'];
    let error='';
    if(file.size<1){
      error='This file is empty. Choose another file.';
    }else if(file.size>2*1024*1024){
      error='This file is over 2 MB. Choose a smaller file.';
    }else if(!allowedExtensions.includes(extension)|| (file.type&&!allowedTypes.includes(file.type))){
      error='Choose a JPG, PNG, or PDF file.';
    }
    idCardInput.setCustomValidity(error);
    if(error){
      idCardInput.setAttribute('aria-invalid','true');
      idCardSelection.classList.add('upload-selection-invalid');
      const message=document.createElement('small');
      message.className='upload-file-error';
      message.setAttribute('role','alert');
      message.textContent=error;
      details.append(message);
      return;
    }
    idCardInput.removeAttribute('aria-invalid');
    if(file.type==='image/jpeg'||file.type==='image/png'||['jpg','jpeg','png'].includes(extension)){
      selectedCardUrl=URL.createObjectURL(file);
      const image=document.createElement('img');
      image.className='upload-thumbnail';
      image.src=selectedCardUrl;
      image.alt='Preview of the selected student ID card';
      idCardSelection.prepend(image);
    }else if(file.type==='application/pdf'||extension==='pdf'){
      const icon=document.createElement('span');
      icon.className='upload-thumbnail upload-pdf-icon';
      const pdfIcon=document.createElement('i');
      pdfIcon.className='fa-solid fa-file-pdf';
      pdfIcon.setAttribute('aria-hidden','true');
      icon.append(pdfIcon);
      idCardSelection.prepend(icon);
    }
  });
  const profilePictureInput=document.getElementById('profile-picture-input');
  const profilePicturePreview=document.getElementById('profile-photo-preview');
  const profilePictureStatus=document.getElementById('profile-photo-status');
  const profilePictureClear=document.querySelector('[data-clear-profile-picture]');
  let profilePicturePreviewUrl='';
  if(profilePictureInput&&profilePicturePreview&&profilePictureStatus){
    const originalPreview=Array.from(profilePicturePreview.childNodes,node=>node.cloneNode(true));
    const hasCurrentPhoto=profilePictureInput.dataset.hasCurrentPhoto==='true';
    const clearProfilePictureSelection=()=>{
      if(profilePicturePreviewUrl)URL.revokeObjectURL(profilePicturePreviewUrl);
      profilePicturePreviewUrl='';
      profilePictureInput.value='';
      profilePicturePreview.replaceChildren(...originalPreview.map(node=>node.cloneNode(true)));
      profilePictureStatus.textContent=hasCurrentPhoto?'Current profile photo':'No profile photo uploaded';
      if(profilePictureClear)profilePictureClear.hidden=true;
    };
    profilePictureInput.addEventListener('change',()=>{
      if(profilePicturePreviewUrl)URL.revokeObjectURL(profilePicturePreviewUrl);
      profilePicturePreviewUrl='';
      profilePicturePreview.replaceChildren(...originalPreview.map(node=>node.cloneNode(true)));
      const file=profilePictureInput.files?.[0];
      if(!file){
        profilePictureStatus.textContent=hasCurrentPhoto?'Current profile photo':'No profile photo uploaded';
        if(profilePictureClear)profilePictureClear.hidden=true;
        return;
      }
      if(profilePictureClear)profilePictureClear.hidden=false;
      if(file.type&&!['image/jpeg','image/png','image/webp'].includes(file.type)){
        profilePictureStatus.textContent='Choose a JPG, PNG, or WebP image.';
        return;
      }
      if(file.size>5*1024*1024){
        profilePictureStatus.textContent='This image is over 5 MB. Choose a smaller file.';
        return;
      }
      profilePicturePreviewUrl=URL.createObjectURL(file);
      const image=document.createElement('img');
      image.alt='Selected profile photo preview';
      image.addEventListener('load',()=>{
        if(profilePicturePreviewUrl===image.src){
          profilePicturePreview.replaceChildren(image);
          profilePictureStatus.textContent='Preview ready · save to apply';
        }
      });
      image.addEventListener('error',()=>{
        if(profilePicturePreviewUrl===image.src){
          profilePicturePreview.replaceChildren(...originalPreview.map(node=>node.cloneNode(true)));
          profilePictureStatus.textContent='This image could not be previewed. Choose another file.';
          profilePicturePreviewUrl='';
          URL.revokeObjectURL(image.src);
        }
      });
      image.src=profilePicturePreviewUrl;
    });
    profilePictureClear?.addEventListener('click',clearProfilePictureSelection);
  }
  const idCardModal=document.getElementById('id-card-modal');
  const idCardStage=document.getElementById('id-card-preview-stage');
  let previewTrigger=null;
  document.querySelectorAll('[data-preview-id]').forEach(button=>button.addEventListener('click',()=>{
    if(!idCardModal||!idCardStage)return;
    previewTrigger=button;
    const id=encodeURIComponent(button.dataset.previewId);
    const source=`admin.php?view=${id}`;
    document.getElementById('id-preview-title').textContent=`Student ID — ${button.dataset.previewName}`;
    idCardStage.replaceChildren();
    if(button.dataset.previewMime==='application/pdf'){
      const frame=document.createElement('iframe');
      frame.src=source;
      frame.title=`Student ID card for ${button.dataset.previewName}`;
      frame.loading='lazy';
      idCardStage.append(frame);
    }else{
      const image=document.createElement('img');
      image.src=source;
      image.alt=`Student ID card for ${button.dataset.previewName}`;
      idCardStage.append(image);
    }
    idCardModal.classList.add('open');
    idCardModal.setAttribute('aria-hidden','false');
    idCardModal.querySelector('[data-close-id-modal]')?.focus();
  }));
  const closeIdCardPreview=()=>{
    if(!idCardModal)return;
    idCardModal.classList.remove('open');
    idCardModal.setAttribute('aria-hidden','true');
    idCardStage?.replaceChildren();
    previewTrigger?.focus();
  };
  document.querySelectorAll('[data-close-id-modal]').forEach(button=>button.addEventListener('click',closeIdCardPreview));
  document.addEventListener('keydown',event=>{
    if(event.key==='Escape'&&idCardModal?.classList.contains('open'))closeIdCardPreview();
  });
  document.querySelectorAll('.kanban-card').forEach(card=>{
    card.addEventListener('dragstart',()=>card.classList.add('dragging'));
    card.addEventListener('dragend',()=>card.classList.remove('dragging'));
  });
  document.querySelectorAll('.kanban-column').forEach(column=>{
    column.addEventListener('dragover',event=>event.preventDefault());
    column.addEventListener('drop',async event=>{
      event.preventDefault();
      const card=document.querySelector('.kanban-card.dragging');
      if(!card)return;
      column.querySelector('.kanban-list').appendChild(card);
      const status=column.dataset.status;
      const csrf=document.querySelector('meta[name="csrf-token"]')?.content||'';
      const response=await fetch('actions/task-actions.php',{
        method:'POST',
        headers:{'Content-Type':'application/json'},
        body:JSON.stringify({task_id:card.dataset.taskId,status,csrf_token:csrf})
      });
      if(!response.ok)location.reload();
    });
  });
});
