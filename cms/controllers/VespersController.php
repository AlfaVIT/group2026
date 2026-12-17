<?php

class VespersController
{
    public function view(): void
    {
        $meetingId = (int)($_GET['meeting_id'] ?? 0);
        $meeting = $meetingId
            ? Db::fetch('SELECT id, date, topic, tag FROM meetings WHERE id = ? AND group_id = ?', [$meetingId, current_group_id()])
            : null;

        if (!$meeting) {
            http_response_code(404);
            view('errors/404', ['title' => 'Встреча не найдена']);
            return;
        }

        $frameDate = date('Y-m-d', strtotime($meeting['date']));
        $inline = !vespers_needs_iframe($frameDate);

        $presentUsers = [];
        $slots = [];
        $readerAssignments = [];

        if ($inline) {
            $slots = vespers_reader_slots($frameDate);
            $presentUsers = $this->presentUsers($meetingId);
            foreach (Db::fetchAll(
                'SELECT passage_key, user_id FROM vespers_readers WHERE meeting_id = ?',
                [$meetingId]
            ) as $row) {
                $readerAssignments[$row['passage_key']] = (int)$row['user_id'];
            }
        }

        $readerNames = [];
        $readerAvatars = [];
        foreach ($presentUsers as $u) {
            $readerNames[(int)$u['id']] = full_name($u);
            $readerAvatars[(int)$u['id']] = user_avatar_url($u);
        }
        $readerMap = [];
        $readerAvatarMap = [];
        foreach ($readerAssignments as $key => $userId) {
            if (!isset($readerNames[$userId])) {
                continue;
            }
            $readerMap[$key] = $readerNames[$userId];
            $readerAvatarMap[$key] = $readerAvatars[$userId];
            if (strpos($key, 'reading:') !== 0) {
                $readerMap['reading:' . $key] = $readerNames[$userId];
                $readerAvatarMap['reading:' . $key] = $readerAvatars[$userId];
            }
        }

        $vespersHtml = '';
        if ($inline) {
            $vespersHtml = vespers_text_html($frameDate, $readerMap, $readerAvatarMap);
        }
        if ($inline && trim($vespersHtml) === '') {
            // данных календаря не хватило — показываем текст приложения во фрейме
            $inline = false;
            $presentUsers = [];
            $slots = [];
            $readerAssignments = [];
        }

        view('vespers', [
            'title' => 'Вечерня братским чином',
            'meeting' => $meeting,
            'frameDate' => $frameDate,
            'vespersInline' => $inline,
            'vespersHtml' => $vespersHtml,
            'presentUsers' => $presentUsers,
            'slots' => $slots,
            'readerAssignments' => $readerAssignments,
            'follow' => $inline ? follow_state($meetingId, Auth::id(), follow_can_lead()) : null,
        ]);
    }

    public function saveReaders(): void
    {
        $meetingId = (int)($_POST['meeting_id'] ?? 0);
        if (!Db::fetch('SELECT id FROM meetings WHERE id = ? AND group_id = ?', [$meetingId, current_group_id()])) {
            http_response_code(404);
            exit('Встреча не найдена');
        }

        $validIds = array_flip(array_map('intval', array_column($this->presentUsers($meetingId), 'id')));

        $toSave = [];
        foreach ((array)($_POST['readers'] ?? []) as $key => $userId) {
            $key = trim((string)$key);
            if ($key === '') {
                continue;
            }
            if ($userId === '' || $userId === null) {
                continue;
            }
            $uid = (int)$userId;
            if (!isset($validIds[$uid])) {
                continue;
            }
            $toSave[$key] = $uid;
        }

        Db::transaction(function () use ($meetingId, $toSave) {
            Db::delete('vespers_readers', ['meeting_id' => $meetingId]);
            foreach ($toSave as $key => $userId) {
                Db::insert('vespers_readers', [
                    'meeting_id' => $meetingId,
                    'passage_key' => $key,
                    'user_id' => $userId,
                    'updated_by' => Auth::id(),
                ]);
            }
        });

        set_flash('Чтецы сохранены');
        redirect(url('vespers', ['meeting_id' => $meetingId]));
    }

    /** Очные участники встречи: активные участники, отметившие своё очное участие (status='present'). */
    private function presentUsers(int $meetingId): array
    {
        $ph = implode(',', array_fill(0, count(ATTENDANCE_ROLES), '?'));
        $params = ATTENDANCE_ROLES;
        $groupSql = '';
        $gid = current_group_id();
        if ($gid > 0) {
            $groupSql = ' AND u.group_id = ?';
            $params[] = $gid;
        }
        $params[] = $meetingId;
        return sort_by_name(Db::fetchAll(
            "SELECT u.id, u.address_term, u.name, u.avatar FROM users u
             WHERE u.is_active = 1 AND u.is_approved = 1 AND u.role IN ($ph)$groupSql
               AND EXISTS (
                   SELECT 1 FROM attendance a
                   WHERE a.meeting_id = ? AND a.user_id = u.id
                     AND a.status = 'present'
               )",
            $params
        ));
    }
}