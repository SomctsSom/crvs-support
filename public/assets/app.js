// CRVS ICT Daily Management System — small progressive enhancements. Everything works without it.
(function () {
  'use strict';

  // Native details menus work with keyboard and touch, even without JavaScript.
  var menus = Array.from(document.querySelectorAll('.nav-menu, .user-menu'));
  menus.forEach(function (menu) {
    menu.addEventListener('toggle', function () {
      if (menu.open) menus.forEach(function (other) { if (other !== menu) other.open = false; });
    });
  });
  document.addEventListener('click', function (e) {
    menus.forEach(function (menu) { if (!menu.contains(e.target)) menu.open = false; });
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') menus.forEach(function (menu) {
      if (menu.open) { menu.open = false; menu.querySelector('summary').focus(); }
    });
  });

  // Confirmation for destructive or final actions
  document.addEventListener('submit', function (e) {
    var btn = e.submitter || e.target.querySelector('[data-confirm]');
    var msg = (btn && btn.getAttribute('data-confirm')) || e.target.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) e.preventDefault();
  });

  // Auto-submit filter selects
  document.querySelectorAll('form.filters select[data-autosubmit]').forEach(function (s) {
    s.addEventListener('change', function () { s.form.submit(); });
  });

  // Daily items editor: add and remove rows
  var items = document.getElementById('items');
  var tpl = document.getElementById('item-template');
  if (items && tpl) {
    var counter = items.querySelectorAll('.item-row:not(.head)').length;
    document.querySelectorAll('[data-add-item]').forEach(function (b) {
      b.addEventListener('click', function () {
        var html = tpl.innerHTML.replace(/__i__/g, 'n' + (counter++));
        items.insertAdjacentHTML('beforeend', html);
        var rows = items.querySelectorAll('.item-row:not(.head)');
        var last = rows[rows.length - 1];
        if (b.getAttribute('data-add-item') === 'urgent') {
          var u = last.querySelector('input[type=checkbox]');
          if (u) u.checked = true;
        }
        var d = last.querySelector('input[type=text]');
        if (d) d.focus();
      });
    });
    items.addEventListener('click', function (e) {
      var r = e.target.closest('.remove');
      if (!r) return;
      var row = r.closest('.item-row');
      if (items.querySelectorAll('.item-row:not(.head)').length > 1) row.remove();
      else row.querySelectorAll('input[type=text]').forEach(function (i) { i.value = ''; });
    });
  }

  // Ticket form: category sets default priority & shows support-document notice when required
  var cat = document.getElementById('category_id');
  var prio = document.getElementById('priority');
  var docNotice = document.getElementById('doc-required-notice');
  if (cat) {
    var syncCat = function () {
      var opt = cat.options[cat.selectedIndex];
      var p = opt && opt.getAttribute('data-priority');
      if (prio && p && !prio.getAttribute('data-touched')) prio.value = p;
      if (docNotice) docNotice.hidden = !(opt && opt.getAttribute('data-requires-doc') === '1');
    };
    cat.addEventListener('change', syncCat);
    syncCat();
    if (prio) prio.addEventListener('change', function () { prio.setAttribute('data-touched', '1'); });
  }

  // Ticket triage form: toggle between Ready -> Generate ICT task and Fixed on the spot
  var triageForm = document.getElementById('triage-form');
  if (triageForm) {
    var escFields = document.getElementById('triage-escalate-fields');
    var fixFields = document.getElementById('triage-fixed-fields');
    var syncTriage = function () {
      var sel = triageForm.querySelector('input[name="outcome"]:checked');
      var isFixed = sel && sel.value === 'fixed';
      if (escFields) escFields.hidden = isFixed;
      if (fixFields) fixFields.hidden = !isFixed;
    };
    triageForm.querySelectorAll('input[name="outcome"]').forEach(function (r) {
      r.addEventListener('change', syncTriage);
    });
    syncTriage();
  }

  // Change form: show outcome section when logging a completed change
  var cform = document.getElementById('change-form');
  if (cform) {
    var catSel = cform.querySelector('[name=category]');
    var verbal = document.getElementById('verbal-approval');
    var sync = function () {
      if (verbal) verbal.hidden = catSel.value !== 'emergency';
    };
    if (catSel) { catSel.addEventListener('change', sync); sync(); }
    var areaSel = document.getElementById('area');
    if (areaSel) {
      areaSel.addEventListener('change', function () {
        var o = areaSel.options[areaSel.selectedIndex];
        [['system_asset', 'system'], ['changed_from', 'from'], ['changed_to', 'to']].forEach(function (p) {
          var f = cform.querySelector('[name=' + p[0] + ']');
          if (f && o && o.getAttribute('data-' + p[1])) f.placeholder = o.getAttribute('data-' + p[1]);
        });
      });
    }
  }

  // Sprint Kanban Board: drag-and-drop, 1-click moves, blocker modal, slide-over drawer
  var board = document.getElementById('kanban-board');
  if (board) {
    var csrf = board.getAttribute('data-csrf') || '';
    var base = board.getAttribute('data-base') || '';
    var backUrl = board.getAttribute('data-back') || '/board';
    var toast = document.getElementById('board-toast');
    var toastTimer = null;
    var blockerDialog = document.getElementById('blocker-dialog');
    var blockerForm = document.getElementById('blocker-form');
    var blockerNote = document.getElementById('blocker-note');
    var blockerCancel = document.getElementById('blocker-cancel');
    var pendingBlockTaskId = null;

    var showToast = function (msg, isErr) {
      if (!toast) return;
      toast.textContent = msg;
      toast.className = 'board-toast' + (isErr ? ' error' : '');
      toast.hidden = false;
      clearTimeout(toastTimer);
      toastTimer = setTimeout(function () { toast.hidden = true; }, 3200);
    };

    var escHtml = function (s) {
      return String(s == null ? '' : s)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    };

    var buildQuickActions = function (id, status) {
      var formStart = function (to, cls, label) {
        return '<form method="post" action="' + escHtml(base + '/tasks/' + id + '/move') + '" data-move-form>'
          + '<input type="hidden" name="_csrf" value="' + escHtml(csrf) + '">'
          + '<input type="hidden" name="_back" value="' + escHtml(backUrl) + '">'
          + '<input type="hidden" name="status" value="' + escHtml(to) + '">'
          + '<button type="submit" class="btn-chip ' + cls + '">' + escHtml(label) + '</button></form>';
      };
      var blockBtn = '<button type="button" class="btn-chip warn" data-move-to="blocked" data-task-id="' + id + '">Block</button>';
      if (status === 'todo') return formStart('in_progress', 'primary', 'Start →') + blockBtn + formStart('done', 'good', 'Done ✓');
      if (status === 'in_progress') return formStart('todo', '', '← To do') + blockBtn + formStart('done', 'good', 'Done ✓');
      if (status === 'blocked') return formStart('in_progress', 'primary', 'Resume →') + formStart('done', 'good', 'Done ✓');
      return formStart('in_progress', '', 'Reopen');
    };

    var syncBoardMetrics = function () {
      var total = 0;
      var done = 0;
      var blocked = 0;
      board.querySelectorAll('.kanban-col').forEach(function (col) {
        var st = col.getAttribute('data-status');
        var dz = col.querySelector('[data-dropzone]');
        var cards = dz ? dz.querySelectorAll('.task-card') : [];
        var cnt = cards.length;
        total += cnt;
        if (st === 'done') done = cnt;
        if (st === 'blocked') blocked = cnt;
        var badgeEl = col.querySelector('[data-col-count]');
        if (badgeEl) badgeEl.textContent = String(cnt);
        var emptyEl = dz ? dz.querySelector('.kanban-empty') : null;
        if (cnt === 0 && dz && !emptyEl) {
          var p = document.createElement('p');
          p.className = 'kanban-empty';
          p.textContent = 'Drop a task here';
          dz.appendChild(p);
        } else if (cnt > 0 && emptyEl) {
          emptyEl.remove();
        }
      });
      var pct = total > 0 ? Math.round((done * 100) / total) : 0;
      var elDone = document.getElementById('bp-done');
      var elTotal = document.getElementById('bp-total');
      var elPct = document.getElementById('bp-pct');
      var elBar = document.getElementById('bp-progress');
      var elBlocked = document.getElementById('bp-blocked');
      if (elDone) elDone.textContent = String(done);
      if (elTotal) elTotal.textContent = String(total);
      if (elPct) elPct.textContent = String(pct);
      if (elBar) { elBar.value = pct; elBar.textContent = pct + '%'; }
      if (elBlocked) { elBlocked.textContent = blocked + ' blocked'; elBlocked.hidden = blocked === 0; }
    };

    var moveCard = function (taskId, toStatus, note) {
      var card = board.querySelector('.task-card[data-task-id="' + taskId + '"]');
      if (!card) return Promise.resolve(false);
      var fromStatus = card.getAttribute('data-status');
      if (fromStatus === toStatus && toStatus !== 'blocked') return Promise.resolve(true);

      var body = new URLSearchParams();
      body.set('_csrf', csrf);
      body.set('status', toStatus);
      if (note) body.set('note', note);

      return fetch(base + '/tasks/' + taskId + '/move', {
        method: 'POST',
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body.toString()
      }).then(function (r) {
        return r.json().then(function (data) { return { status: r.status, data: data }; });
      }).then(function (res) {
        if (!res.data || !res.data.ok) {
          showToast((res.data && res.data.error) || 'Could not move task.', true);
          return false;
        }
        var targetDz = board.querySelector('[data-dropzone="' + toStatus + '"]');
        if (targetDz) {
          var emptyEl = targetDz.querySelector('.kanban-empty');
          if (emptyEl) emptyEl.remove();
          targetDz.prepend(card);
        }
        card.setAttribute('data-status', toStatus);
        var blkBox = card.querySelector('.task-blocker-box');
        if (blkBox) {
          if (toStatus === 'blocked' && res.data.task.blocked_reason) {
            blkBox.querySelector('.blocker-text').textContent = res.data.task.blocked_reason;
            blkBox.hidden = false;
          } else {
            blkBox.hidden = true;
          }
        }
        var qa = card.querySelector('[data-quick-actions]');
        if (qa) qa.innerHTML = buildQuickActions(taskId, toStatus);
        syncBoardMetrics();
        var msg = res.data.task.ref + ' moved to ' + res.data.task.status_label + '.';
        if (res.data.resolved_ticket) msg += ' Linked ticket ' + res.data.resolved_ticket + ' auto-resolved!';
        showToast(msg);
        return true;
      }).catch(function () {
        showToast('Network error moving task.', true);
        return false;
      });
    };

    var promptBlocker = function (taskId) {
      if (blockerDialog && typeof blockerDialog.showModal === 'function') {
        pendingBlockTaskId = taskId;
        if (blockerNote) blockerNote.value = '';
        blockerDialog.showModal();
        if (blockerNote) blockerNote.focus();
      } else {
        var reason = window.prompt('What is blocking this task?');
        if (reason && reason.trim()) moveCard(taskId, 'blocked', reason.trim());
      }
    };

    if (blockerForm) {
      blockerForm.addEventListener('submit', function (e) {
        e.preventDefault();
        var reason = blockerNote ? blockerNote.value.trim() : '';
        if (!reason || !pendingBlockTaskId) return;
        var tid = pendingBlockTaskId;
        pendingBlockTaskId = null;
        blockerDialog.close();
        moveCard(tid, 'blocked', reason);
      });
    }
    if (blockerCancel && blockerDialog) {
      blockerCancel.addEventListener('click', function () {
        pendingBlockTaskId = null;
        blockerDialog.close();
      });
    }

    // Drag and drop on movable task blocks
    var draggedId = null;
    board.addEventListener('dragstart', function (e) {
      var card = e.target.closest('.task-card[data-can-move="1"]');
      if (!card) return;
      draggedId = card.getAttribute('data-task-id');
      card.classList.add('dragging');
      if (e.dataTransfer) {
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', draggedId);
      }
    });
    board.addEventListener('dragend', function () {
      board.querySelectorAll('.task-card.dragging').forEach(function (c) { c.classList.remove('dragging'); });
      board.querySelectorAll('.kanban-dropzone.drag-over').forEach(function (z) { z.classList.remove('drag-over'); });
      draggedId = null;
    });
    board.querySelectorAll('[data-dropzone]').forEach(function (dz) {
      dz.addEventListener('dragover', function (e) {
        if (!draggedId) return;
        e.preventDefault();
        if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
        dz.classList.add('drag-over');
      });
      dz.addEventListener('dragleave', function (e) {
        if (!dz.contains(e.relatedTarget)) dz.classList.remove('drag-over');
      });
      dz.addEventListener('drop', function (e) {
        e.preventDefault();
        dz.classList.remove('drag-over');
        var tid = draggedId || (e.dataTransfer && e.dataTransfer.getData('text/plain'));
        if (!tid) return;
        var toStatus = dz.getAttribute('data-dropzone');
        if (toStatus === 'blocked') promptBlocker(tid);
        else moveCard(tid, toStatus, '');
      });
    });

    // Quick-move forms & Block buttons on cards
    board.addEventListener('submit', function (e) {
      var form = e.target.closest('form[data-move-form]');
      if (!form) return;
      e.preventDefault();
      var card = form.closest('.task-card');
      var tid = card && card.getAttribute('data-task-id');
      var st = form.querySelector('[name="status"]');
      if (tid && st) moveCard(tid, st.value, '');
    });
    board.addEventListener('click', function (e) {
      var blk = e.target.closest('[data-move-to="blocked"]');
      if (blk) {
        promptBlocker(blk.getAttribute('data-task-id'));
        return;
      }
      var openBtn = e.target.closest('[data-open-drawer]');
      if (openBtn) {
        openDrawer(openBtn.getAttribute('data-open-drawer'));
      }
    });

    // Slide-over task detail drawer
    var drawer = document.getElementById('task-drawer');
    var backdrop = document.getElementById('drawer-backdrop');
    var drawerClose = document.getElementById('drawer-close');
    var drRef = document.getElementById('dr-ref');
    var drTitle = document.getElementById('dr-title');
    var drBody = document.getElementById('drawer-body');

    var closeDrawer = function () {
      if (drawer) drawer.hidden = true;
      if (backdrop) backdrop.hidden = true;
    };
    if (drawerClose) drawerClose.addEventListener('click', closeDrawer);
    if (backdrop) backdrop.addEventListener('click', closeDrawer);
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && drawer && !drawer.hidden) closeDrawer();
    });

    var openDrawer = function (taskId) {
      if (!drawer || !drBody) return;
      drawer.hidden = false;
      if (backdrop) backdrop.hidden = false;
      if (drRef) drRef.textContent = 'Loading…';
      if (drTitle) drTitle.textContent = '';
      drBody.innerHTML = '<p class="muted">Loading task details…</p>';

      fetch(base + '/tasks/' + taskId + '/drawer', {
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
      }).then(function (r) { return r.json(); }).then(function (data) {
        if (!data || !data.ok) {
          drBody.innerHTML = '<p class="muted">Could not load task details.</p>';
          return;
        }
        var t = data.task;
        if (drRef) drRef.textContent = t.ref + ' · ' + t.sprint_name;
        if (drTitle) drTitle.textContent = t.title;

        var html = '';
        if (t.status === 'blocked' && t.blocked_reason) {
          html += '<div class="notice bad"><strong>Blocked:</strong> ' + escHtml(t.blocked_reason) + '</div>';
        }
        if (t.can_update) {
          html += '<div class="actions">';
          [['todo', 'To do'], ['in_progress', 'In progress'], ['blocked', 'Blocked'], ['done', 'Done']].forEach(function (pair) {
            var active = t.status === pair[0] ? ' primary' : '';
            html += '<button type="button" class="btn small' + active + '" data-drawer-move="' + pair[0] + '" data-task-id="' + t.id + '">' + escHtml(pair[1]) + '</button>';
          });
          html += '</div>';
        }

        html += '<dl class="meta">'
          + '<dt>Status</dt><dd><strong>' + escHtml(t.status_label) + '</strong> · ' + escHtml(t.priority_label) + '</dd>'
          + '<dt>Assigned to</dt><dd>' + escHtml(t.assignee_name) + ' (' + escHtml(t.unit_name) + ')</dd>'
          + '<dt>Due date</dt><dd class="' + (t.is_overdue ? 'overdue' : '') + '">' + escHtml(t.due_date) + (t.is_overdue ? ' · overdue' : '') + '</dd>'
          + '<dt>Time spent</dt><dd>' + escHtml(t.duration) + (t.estimate_hours ? ' (est. ' + escHtml(t.estimate_hours) + ')' : '') + '</dd>'
          + '<dt>Created by</dt><dd>' + escHtml(t.creator_name) + '</dd>';
        if (t.ticket_ref) {
          html += '<dt>Support ticket</dt><dd><a class="mono" href="' + escHtml(t.ticket_url) + '">' + escHtml(t.ticket_ref) + '</a> ' + escHtml(t.ticket_title) + '</dd>';
        }
        html += '</dl>';

        if (t.description) {
          html += '<div class="drawer-section"><h3>Description</h3><p class="pre">' + escHtml(t.description) + '</p></div>';
        }
        if (data.files && data.files.length) {
          html += '<div class="drawer-section"><h3>Support documents (' + data.files.length + ')</h3><ul class="files">';
          data.files.forEach(function (f) {
            html += '<li><a href="' + escHtml(f.url) + '">📎 ' + escHtml(f.original_name) + '</a> <span class="muted small">· ' + escHtml(f.source) + ' · ' + escHtml(f.uploader) + '</span></li>';
          });
          html += '</ul></div>';
        }

        html += '<div class="actions">'
          + '<a class="btn small" href="' + escHtml(t.task_url) + '">Open full page</a>'
          + (t.can_manage ? '<a class="btn small" href="' + escHtml(t.edit_url) + '">Edit task</a>' : '')
          + '</div>';

        html += '<div class="drawer-section"><h3>Comments (<span id="dr-comment-count">' + data.comments.length + '</span>)</h3>'
          + '<div class="stack" id="dr-comments">';
        if (!data.comments.length) {
          html += '<p class="muted small" id="dr-no-comments">No comments yet.</p>';
        } else {
          data.comments.forEach(function (c) {
            html += '<div class="comment"><div class="who"><strong>' + escHtml(c.full_name) + '</strong> · ' + escHtml(c.created_at) + '</div><div class="pre">' + escHtml(c.body) + '</div></div>';
          });
        }
        html += '</div>'
          + '<form class="stack" id="dr-comment-form" data-task-id="' + t.id + '">'
          + '<label class="field"><span>Add a comment</span><textarea name="body" rows="2" maxlength="5000" required placeholder="Write an update or directive…"></textarea></label>'
          + '<div class="actions"><button type="submit" class="btn small primary">Post comment</button></div>'
          + '</form></div>';

        if (data.events && data.events.length) {
          html += '<div class="drawer-section"><h3>Activity</h3><ul class="timeline">';
          data.events.forEach(function (ev) {
            var detail = ev.event === 'status' ? (ev.from_value + ' → ' + ev.to_value) : (ev.event + (ev.to_value ? ': ' + ev.to_value : ''));
            html += '<li><strong>' + escHtml(ev.full_name) + '</strong> ' + escHtml(detail)
              + (ev.note ? '<div class="small muted">' + escHtml(ev.note) + '</div>' : '')
              + '<div class="when">' + escHtml(ev.created_at) + '</div></li>';
          });
          html += '</ul></div>';
        }

        drBody.innerHTML = html;
      }).catch(function () {
        drBody.innerHTML = '<p class="muted">Failed to load task details.</p>';
      });
    };

    if (drBody) {
      drBody.addEventListener('click', function (e) {
        var mv = e.target.closest('[data-drawer-move]');
        if (!mv) return;
        var tid = mv.getAttribute('data-task-id');
        var to = mv.getAttribute('data-drawer-move');
        if (to === 'blocked') {
          closeDrawer();
          promptBlocker(tid);
        } else {
          moveCard(tid, to, '').then(function (ok) { if (ok) openDrawer(tid); });
        }
      });

      drBody.addEventListener('submit', function (e) {
        var cform = e.target.closest('#dr-comment-form');
        if (!cform) return;
        e.preventDefault();
        var tid = cform.getAttribute('data-task-id');
        var ta = cform.querySelector('textarea');
        var text = ta ? ta.value.trim() : '';
        if (!text) return;
        var body = new URLSearchParams();
        body.set('_csrf', csrf);
        body.set('body', text);
        fetch(base + '/tasks/' + tid + '/quick-comment', {
          method: 'POST',
          headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/x-www-form-urlencoded' },
          body: body.toString()
        }).then(function (r) { return r.json(); }).then(function (res) {
          if (!res || !res.ok) {
            showToast((res && res.error) || 'Could not post comment.', true);
            return;
          }
          if (ta) ta.value = '';
          var noC = document.getElementById('dr-no-comments');
          if (noC) noC.remove();
          var list = document.getElementById('dr-comments');
          if (list) {
            var div = document.createElement('div');
            div.className = 'comment';
            div.innerHTML = '<div class="who"><strong>' + escHtml(res.comment.full_name) + '</strong> · ' + escHtml(res.comment.created_at) + '</div><div class="pre">' + escHtml(res.comment.body) + '</div>';
            list.appendChild(div);
          }
          var cntEl = document.getElementById('dr-comment-count');
          if (cntEl) cntEl.textContent = String(parseInt(cntEl.textContent || '0', 10) + 1);
          // Update comment count badge on the card too
          var card = board.querySelector('.task-card[data-task-id="' + tid + '"]');
          if (card) {
            var metaRight = card.querySelector('.task-meta-right');
            var cBtn = card.querySelector('.comment-count-btn');
            if (cBtn) {
              var n = parseInt(cBtn.textContent.replace(/\D/g, '') || '0', 10) + 1;
              cBtn.textContent = '💬 ' + n;
            } else if (metaRight) {
              var b = document.createElement('button');
              b.type = 'button';
              b.className = 'comment-count-btn';
              b.setAttribute('data-open-drawer', tid);
              b.title = 'View comments';
              b.textContent = '💬 1';
              metaRight.appendChild(b);
            }
          }
          showToast('Comment posted.');
        }).catch(function () {
          showToast('Network error posting comment.', true);
        });
      });
    }
  }
})();
