<?php
function admin_data_step()
{
    extract($GLOBALS);
    switch ($data) {
        case text_starts_with($data, 'ordercodescope_'):
            check_allow('payments');
            $draft = json_decode($admin['data'] ?? '', true) ?: [];
            if ($astep !== 'cr_order' || ($draft['field'] ?? '') !== 'scope_item'
                || !preg_match('/^ordercodescope_(page|pick)_(product|category)_(\d+)$/D', $data, $choice)
                || ($draft['scope']['type'] ?? '') !== $choice[2]) {
                alert_admin(['none']);
                break;
            }

            [, $action, $type, $value] = $choice;
            $id = (int) $value;
            if ($action === 'page') {
                edk_admin(['order_code_targets', order_code_targets($type, $id)]);
            } else {
                $target = $db->get(order_code_target_table($type), ['id'], ['id' => $id]);
                if (!$target) {
                    alert_admin(['order_code_target_missing'], true);
                    edk_admin(['order_code_targets', order_code_targets($type)]);
                    break;
                }

                $draft['scope'] = ['type' => $type, 'id' => (int) $target['id']];
                $draft['field'] = 'mode';
                admin_data(['data[JSON]' => $draft]);
                $bot->delete_msg($cid, $message_id);
                sm_admin(['cr_order', 'mode'], ['order_code_step', 'mode']);
            }
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'adminaccess_'):
            if (!in_array($fid, admins)
                || !preg_match('/^adminaccess_(main|sub|notifications)-([a-z_]+)-(\d+)$/D', $data, $match)
                || $match[3] == $fid || $match[3] == admins[0]) {
                alert_admin(['not_access']);
                break;
            }
            [, $section, $setting, $id] = $match;
            $id = (int) $id;
            if ($section === 'notifications' && in_array($id, admins)) {
                alert_admin(['not_access']);
                break;
            }
            $user_status = db_named_lock('admin_access_' . $id, 1, function () use ($db, $section, $setting, $id) {
                $current = json_decode((string) $db->get('admins', 'access', ['user_id' => $id]), true);
                $is_notification = isset(admin_self_defaults()[$setting]);
                $valid = $section === 'notifications' ? $is_notification : !$is_notification && isset($current[$section][$setting]);
                if (!$current || !$valid) {
                    return [];
                }

                $current[$section][$setting] = empty($current[$section][$setting]) ? 1 : 0;
                $saved = $db->update('admins', ['access[JSON]' => $current], ['user_id' => $id]);
                return $saved && $saved->rowCount() === 1 ? $current : [];
            });
            if (!$user_status) {
                alert_admin([$user_status === null ? 'admin_access_busy' : 'not_access']);
                break;
            }
            alert_admin([$user_status[$section][$setting] ? 'online_status' : 'offline_status']);
            edk_admin(['show_access_admin', $user_status, $id]);
            break;
        case text_starts_with($data, 'adminself_'):
            $setting = substr($data, strlen('adminself_'));
            $current = db_named_lock('admin_access_' . (int) $fid, 1, function () use ($db, $fid, $setting) {
                $current = json_decode((string) $db->get('admins', 'access', ['user_id' => $fid]), true);
                $notifications = admin_allowed_notifications($current, $fid);
                if (!$current || !isset($notifications[$setting])) {
                    return [];
                }

                $current['self'][$setting] = $notifications[$setting] ? 0 : 1;
                unset($current['sub'][$setting]);
                $saved = $db->update('admins', ['access[JSON]' => $current], ['user_id' => $fid]);
                return $saved && $saved->rowCount() === 1 ? $current : [];
            });
            if (!$current) {
                alert_admin([$current === null ? 'admin_access_busy' : 'not_access']);
                break;
            }
            alert_admin([$current['self'][$setting] ? 'online_status' : 'offline_status']);
            edk_admin(['self_settings', admin_allowed_notifications($current, $fid)]);
            break;
        case text_starts_with($data, 'adminupacces_'):
            $id = substr($data, strlen('adminupacces_'));
            if (!in_array($fid, admins) || !ctype_digit($id) || $id == $fid || $id == admins[0]) {
                alert_admin(['not_access']);
                break;
            }
            $user_status = json_decode((string) $db->get('admins', 'access', ['user_id' => $id]), true);
            if (!$user_status) {
                alert_admin(['hasn_admin']);
                break;
            }

            edk_admin(['show_access_admin', $user_status, $id]);
            alert_admin(['update_status']);
            break;
        case text_starts_with($data, 'adminapi_up_'):
            $str = str_replace('adminapi_up_', '', $data);
            $info_api = $db->get('apis', '*', ['id' => $str]);
            if ($info_api) {
                edt_admin(['edit_api_info', $info_api, true], ['edit_api_update', $info_api['id']]);
            }
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'adminoff_api_'):
            $str = str_replace('adminoff_api_', '', $data);
            $ex = explode('_', $str);
            $type = $ex[0];
            $id = $ex[1];
            $infobut = $db->get('apis', $type, ['id' => $id]);
            if ($infobut == 1) {
                $of = 0;
                alert_admin(['offline_status'], false);
            } else {
                $of = 1;
                alert_admin(['online_status'], false);
            }
            $db->update('apis', [$type => $of], ['id' => $id]);

            $result = $db->select('apis', '*', ['LIMIT' => 95]);
            edk_admin(['status_api', $result]);

            break;
        case text_starts_with($data, 'adminoff_payment_'):
            $str = str_replace('adminoff_payment_', '', $data);
            $ex = explode('_', $str);
            $type = $ex[0];
            $id = $ex[1];
            $infobut = $db->get('payment_gateways', $type, ['id' => $id]);
            if ($infobut == 1) {
                $of = 0;
                alert_admin(['offline_status'], false);
            } else {
                $of = 1;
                alert_admin(['online_status'], false);
            }

            $db->update('payment_gateways', [$type => $of], ['id' => $id]);

            $result = $db->select('payment_gateways', '*');

            edk_admin(['payments_status', $result]);
            break;
        case text_starts_with($data, '/edit_'):
            $str = str_replace('/edit_', '', $data);
            $ex = explode('_', $str);
            $bot->delete_msg($fid, $message_id);
            if (in_array($admin['step'], ['edit_3', 'edit_2', 'edit_1'])) {
                $type = $ex['0'];
                $id = $ex['1'];
                switch ($type) {
                    case 'category':
                        $result = $db->get('categories', '*', ['id' => $id]);
                        if ($result['category_id'] == null) {
                            admin_data(['step' => 'edit_info', 'data[JSON]' => ['type' => 'category', 'id' => $id]]);

                            $un = $db->has('categories', ['category_id' => $result['id']]);

                            sm_admin(['edit_category_info', $result, $un, false], ['update_info', 'category', $result['id']]);

                            sm_admin(['edit_products_panel'], ['edit_products_panel', 'category']);
                        } else {
                            admin_data(['step' => 'edit_info', 'data[JSON]' => ['type' => 'under', 'id' => $id]]);

                            sm_admin(['edit_under_info', $result, false], ['update_info', 'under', $result['id']]);

                            sm_admin(['edit_products_panel'], ['edit_products_panel', 'under']);
                        }
                        break;
                    case 'product':
                        $result = $db->get('products', '*', ['id' => $id]);

                        $admin_data = json_decode($admin['data'], true) ?: [];
                        $admin_data['type'] = 'product';
                        $admin_data['id'] = $id;
                        admin_data(['step' => 'edit_info', 'data[JSON]' => $admin_data]);

                        sm_admin(['edit_product_info', $result, false], ['update_info', 'product', $result['id'], $result['is_usd'] ?? 0, $result['is_pin'] ?? 0]);

                        sm_admin(['edit_products_panel'], ['edit_products_panel', 'product', $result['api']]);

                        break;
                }
            }
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'adminpro_up_'):
            $str = str_replace('adminpro_up_', '', $data);
            $ex = explode('_', $str);
            $type = $ex['0'];
            $id = $ex['1'];

            switch ($type) {
                case 'category':
                    $result = $db->get('categories', '*', ['id' => $id]);
                    if ($result['category_id'] == null) {
                        $un = $db->has('categories', ['category_id' => $result['id']]);
                        edt_admin(['edit_category_info', $result, $un, true], ['update_info', 'category', $result['id']]);
                    } else {
                        edt_admin(['edit_under_info', $result, true], ['update_info', 'under', $result['id']]);
                    }
                    break;
                case 'product':
                    $result = $db->get('products', '*', ['id' => $id]);
                    edt_admin(['edit_product_info', $result, true], ['update_info', 'product', $result['id'], $result['is_usd'] ?? 0, $result['is_pin'] ?? 0]);
                    break;
            }
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'adminpro_usd_toggle_'):
            check_allow('products');
            $prod_id = str_replace('adminpro_usd_toggle_', '', $data);
            $result  = $db->get('products', '*', ['id' => $prod_id]);
            if ($result) {
                $new_usd = $result['is_usd'] ? 0 : 1;
                $db->update('products', ['is_usd' => $new_usd], ['id' => $prod_id]);
                edt_admin(['edit_product_info', array_merge($result, ['is_usd' => $new_usd]), true], ['update_info', 'product', $prod_id, $new_usd, $result['is_pin'] ?? 0]);
            }
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'adminpro_pin_toggle_'):
            $prod_id = str_replace('adminpro_pin_toggle_', '', $data);
            $result  = $db->get('products', '*', ['id' => $prod_id]);
            if ($result) {
                $new_pin = empty($result['is_pin']) ? 1 : 0;
                $db->update('products', ['is_pin' => $new_pin], ['id' => $prod_id]);
                edt_admin(['edit_product_info', array_merge($result, ['is_pin' => $new_pin]), true], ['update_info', 'product', $prod_id, $result['is_usd'] ?? 0, $new_pin]);
            }
            alert_admin(['none']);
            break;

        case text_starts_with($data, 'update_api_info_'):
            check_allow('products');
            $str = str_replace('update_api_info_', '', $data);
            if ($admin['step'] === 'update_api_2' && in_array($str, ['1', '2', '3', '4', '5', '6', '7'], true)) {
                edt_admin(['update_api_info_' . $str], ['update_api_info_confirm', $str]);
            }
            alert_admin(['none']);
            break;

        case 'autoup_menu':
        case 'autoup_back':
            check_allow('products');
            if ($admin['step'] === 'update_api_2') {
                $admin_data = json_decode($admin['data'], true);
                admin_data(['step' => 'update_api_2', 'data[JSON]' => ['api_id' => $admin_data['api_id']]]);
                auto_update_panel((int) $admin_data['api_id']);
            }
            alert_admin(['none']);
            break;
        case 'autoup_new':
            check_allow('products');
            if ($admin['step'] == 'update_api_2') {
                $admin_data = json_decode($admin['data'], true);
                $api_id = (int) $admin_data['api_id'];
                if (auto_update_get($api_id)) {
                    auto_update_panel($api_id);
                } else {
                    $p_s = auto_update_default_settings();
                    admin_data(['step' => 'update_api_4', 'data[JSON]' => ['api_id' => $api_id, 'update_type' => 6, 'p_s' => $p_s, 'auto' => 1, 'auto_edit' => 0]]);
                    admin_update_api_settings(['api_id' => $api_id, 'update_type' => 6, 'p_s' => $p_s, 'auto' => 1]);
                }
            }
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'autoup_set_'):
            check_allow('products');
            $rule = $db->get('auto_updates', '*', ['id' => (int) str_replace('autoup_set_', '', $data)]);
            if ($rule && $admin['step'] == 'update_api_2') {
                $current = auto_update_get((int) $rule['api_id']);
                admin_data(['step' => 'update_api_4', 'data[JSON]' => ['api_id' => (int) $rule['api_id'], 'update_type' => 6, 'p_s' => $current['settings'], 'auto' => 1, 'auto_edit' => (int) $rule['id']]]);
                admin_update_api_settings(['api_id' => $rule['api_id'], 'update_type' => 6, 'p_s' => $current['settings'], 'auto' => 1]);
            }
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'autoup_ivedit_'):
            check_allow('products');
            $rule = $db->get('auto_updates', '*', ['id' => (int) str_replace('autoup_ivedit_', '', $data)]);
            if ($rule && $admin['step'] == 'update_api_2') {
                admin_data(['step' => 'update_api_auto_interval', 'data[JSON]' => ['api_id' => (int) $rule['api_id'], 'auto' => 1, 'auto_edit' => (int) $rule['id']]]);
                edt_admin(['auto_update_interval'], ['auto_update_interval_kb']);
            }
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'autoup_iv_'):
            check_allow('products');
            $val = str_replace('autoup_iv_', '', $data);
            $admin_data = json_decode($admin['data'], true);
            if ($admin['step'] === 'update_api_auto_interval' && !empty($admin_data['auto'])) {
                if ($val === 'custom') {
                    $r = sm_admin(['auto_update_custom_iv'], ['update_api_input_back'])['result']['message_id'];
                    $admin_data['msgid1'] = $message_id;
                    $admin_data['msgid2'] = $r;
                    admin_data(['step' => 'autoup_custom_iv', 'data[JSON]' => $admin_data]);
                } elseif (ctype_digit($val)) {
                    auto_update_save_interval((int) $val);
                }
            }
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'autoup_toggle_'):
            check_allow('products');
            $rule = $db->get('auto_updates', '*', ['id' => (int) str_replace('autoup_toggle_', '', $data)]);
            if ($rule) {
                $on = $rule['status'] ? 0 : 1;
                # switched on again: the first run comes after one interval
                $db->update('auto_updates', $on ? ['status' => 1, 'last_run' => time(), 'fails' => 0] : ['status' => 0], ['id' => $rule['id']]);
                auto_update_panel((int) $rule['api_id']);
                alert_admin([$on ? 'online_status' : 'offline_status']);
            } else {
                alert_admin(['none']);
            }
            break;
        case text_starts_with($data, 'autoup_rep_'):
            check_allow('products');
            $rule = $db->get('auto_updates', '*', ['id' => (int) str_replace('autoup_rep_', '', $data)]);
            if ($rule) {
                $current = auto_update_get((int) $rule['api_id']);
                $current['settings']['report_empty'] = $current['settings']['report_empty'] ? 0 : 1;
                $db->update('auto_updates', ['settings[JSON]' => $current['settings']], ['id' => $rule['id']]);
                auto_update_panel((int) $rule['api_id']);
                alert_admin([$current['settings']['report_empty'] ? 'online_status' : 'offline_status']);
            } else {
                alert_admin(['none']);
            }
            break;
        case text_starts_with($data, 'autoup_run_'):
            check_allow('products');
            $rule = $db->get('auto_updates', '*', ['id' => (int) str_replace('autoup_run_', '', $data)]);
            if ($rule) {
                edt_admin(['update_api_wait']);
                $result = run_auto_update(auto_update_get((int) $rule['api_id']), false);
                auto_update_panel((int) $rule['api_id']);
                if (!empty($result['report_key'])) {
                    sm_admin(['update_report_link', 'https://' . $domin . '/update_report.php?k=' . $result['report_key'], 'update']);
                }
            }
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'autoup_del_'):
            check_allow('products');
            $rule = $db->get('auto_updates', '*', ['id' => (int) str_replace('autoup_del_', '', $data)]);
            if ($rule) {
                edt_admin(['auto_update_delete_confirm'], ['auto_update_delete_kb', (int) $rule['id']]);
            }
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'autoup_delok_'):
            check_allow('products');
            $rule = $db->get('auto_updates', '*', ['id' => (int) str_replace('autoup_delok_', '', $data)]);
            if ($rule) {
                $api_id = (int) $rule['api_id'];
                $currency = supplier_price_currency($api_id);
                if ($currency !== null) {
                    save_supplier_price_currency($api_id, $currency, true);
                }
                $db->delete('auto_updates', ['id' => $rule['id']]);
                auto_update_panel($api_id);
                alert_admin(['auto_update_deleted']);
            } else {
                alert_admin(['none']);
            }
            break;

        case text_starts_with($data, 'update_api_back_'):
            check_allow('products');
            admin_update_api_back(substr($data, strlen('update_api_back_')), $admin);
            alert_admin(['none']);
            break;
        case 'update_api_cancel_input':
            check_allow('products');
            $draft = json_decode($admin['data'] ?? '', true) ?: [];
            if ((int) ($draft['msgid2'] ?? 0) === (int) $message_id) {
                admin_update_api_cancel_input($admin['step'], $draft);
            }
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'update_api_type_'):
            check_allow('products');
            $str = str_replace('update_api_type_', '', $data);
            if ($admin['step'] === 'update_api_2' && in_array($str, ['1', '2', '3', '4', '5', '6', '7'], true)) {
                $admin_data = json_decode($admin['data'], true);
                $result_api = $db->get('apis', '*', ['id' => $admin_data['api_id']]);
                if (!$result_api) {
                    alert_admin(['not_found_api'], true);
                    break;
                }
                if ($str !== '6') {
                    $services = $api->services($result_api);
                    if (empty($services['result']) || !is_array($services['data'] ?? null)) {
                        alert_admin(['update_api_import_services_failed'], true);
                        break;
                    }
                }
                switch ($str) {
                    case '1':
                        $list = [];
                        $count = 0;
                        foreach ($services['data'] as $row) {

                            if ($row['category'] !== '' && !in_array($row['category'], $list, true)) {
                                $count += 1;
                                $list[] = $row['category'];
                            }
                        }
                        $counts = [$count];
                        break;
                    case '2':
                        $list = [];
                        $count = 0;
                        foreach ($services['data'] as $row) {
                            if ($row['category'] !== '' && !in_array($row['category'], $list, true)) {
                                $name_category = catalog_name($row['category'], 130);
                                if (catalog_by_name('categories', $name_category, [], 'id')) {
                                    $count += 1;
                                    $list[] = $row['category'];
                                }
                            }
                        }
                        $count2 = 0;
                        foreach ($services['data'] as $row) {
                            if (in_array($row['category'], $list, true)) {
                                $count2 += 1;
                            }
                        }

                        $counts = [$count, $count2];
                        break;
                    case '3':
                        $list = [];
                        $count = 0;
                        foreach ($services['data'] as $row) {

                            if ($row['category'] !== '' && !in_array($row['category'], $list, true)) {
                                $count += 1;
                                $list[] = $row['category'];
                            }
                        }

                        $counts = [$count];
                        break;
                    case '4':
                        $list = [];
                        $count = 0;
                        foreach ($services['data'] as $row) {

                            if ($row['name'] !== '' && !in_array($row['name'], $list, true)) {
                                $count += 1;
                                $list[] = $row['name'];
                            }
                        }

                        $counts = [$count];
                        break;
                    case '5':
                        $list = [];
                        $list2 = [];
                        $count = 0;
                        foreach ($services['data'] as $row) {

                            if ($row['category'] !== '' && !in_array($row['category'], $list, true)) {
                                $count += 1;
                                $list[] = $row['category'];
                            }
                        }

                        $count2 = 0;
                        foreach ($services['data'] as $row) {
                            if ($row['name'] !== '' && !in_array($row['name'], $list2, true)) {
                                $count2 += 1;
                                $list2[] = $row['name'];
                            }
                        }

                        $counts = [$count, $count2];
                        break;
                    case '7':
                        $list = [];
                        $count = 0;
                        foreach ($services['data'] as $row) {
                            if ($row['category'] !== '' && !in_array($row['category'], $list, true)) {
                                $count += 1;
                                $list[] = $row['category'];
                            }
                        }
                        $counts = [$count];
                        break;
                    case '6':
                        $count = $db->count('products', ['api' => $result_api['name']]);
                        $counts = [$count];
                        break;
                }
                $admin_data = ['api_id' => $admin_data['api_id'], 'update_type' => (int) $str, 'counts' => $counts];
                admin_data(['step' => 'update_api_3', 'data[JSON]' => $admin_data]);
                edt_admin(['update_api_2'], ['update_api_type_' . $str, ...$counts]);
            }
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'update_api_ok_'):
            check_allow('products');
            $str = str_replace('update_api_ok_', '', $data);
            $admin_data = json_decode($admin['data'], true);
            if ($admin['step'] === 'update_api_3' && $str === (string) ($admin_data['update_type'] ?? '')) {
                $result_api = $db->get('apis', '*', ['id' => $admin_data['api_id']]);
                if (!$result_api) {
                    alert_admin(['not_found_api'], true);
                    break;
                }
                if ($str === '1' || $str === '3') {
                    $services = $api->services($result_api);
                    if (empty($services['result']) || !is_array($services['data'] ?? null)) {
                        alert_admin(['update_api_import_services_failed'], true);
                        break;
                    }
                }
                switch ($str) {
                    case '1':

                        $list = [];
                        $count = 0;
                        foreach ($services['data'] as $row) {
                            if ($row['category'] !== '' && !in_array($row['category'], $list, true)) {
                                $count += 1;
                                $list[] = $row['category'];
                            }
                        }
                        $add_count = 0;

                        foreach ($list as $service) {

                            $name_category = catalog_name($service, 130);
                            $text_en = js($name_category);
                            if ($name_category !== '' && !catalog_by_name('categories', $name_category, ['category_id' => null], 'id')) {

                                $ordering = (int) $db->max('categories', 'ordering', ['category_id' => null]);
                                $ordering += 1;
                                $in_data = [
                                    'name' => $text_en,
                                    'category_id' => null,
                                    'status' => 1,
                                    'ordering' => $ordering,
                                ];
                                $db->insert('categories', $in_data);
                                if ($db->id()) {
                                    $add_count += 1;
                                }
                            }
                        }
                        admin_update_api_finish((int) $admin_data['api_id'], ['update_api_ok', 1, $add_count]);
                        break;
                    case '2':
                        $admin_data['p_s'] ??= ['up' => 0, 'round' => 0, 'next' => 0];
                        admin_data(['step' => 'update_api_4', 'data[JSON]' => $admin_data]);
                        admin_update_api_settings($admin_data);
                        break;
                    case '3':
                        $list = [];
                        $categories = [];
                        $count = 0;
                        foreach ($services['data'] as $row) {
                            if ($row['category'] !== '' && !in_array($row['category'], $list, true)) {
                                $count += 1;
                                $list[] = $row['category'];
                            }
                        }
                        $add_count = 0;
                        $i = 0;
                        foreach ($list as $service) {

                            $name_category = catalog_name($service, 130);
                            if ($name_category !== '' && !catalog_by_name('categories', $name_category, [], 'id')) {
                                $categories[$i] = $name_category;
                                $i += 1;
                            }
                        }

                        $admin_data['page_number'] = 1;
                        file_put_contents(ROOTPATH . '/temp/' . $fid . '.json', json_encode($categories));
                        admin_data(['step' => 'update_api_4', 'data[JSON]' => $admin_data]);
                        edt_admin(['update_api_2'], ['update_api_select_product', $categories, 'category', 1]);
                        break;
                    case '4':
                        if ($db->has('categories', ['id[>]' => 0])) {

                            $admin_data['p_s'] ??= ['up' => 0, 'round' => 0, 'next' => 0];
                            admin_data(['step' => 'update_api_4', 'data[JSON]' => $admin_data]);
                            admin_update_api_settings($admin_data);
                        } else {
                            sm_admin(['error_add_products_auto_1']);
                        }
                        break;
                    case '5':
                    case '7':
                        $admin_data['p_s'] ??= ['up' => 0, 'round' => 0, 'next' => 0];
                        admin_data(['step' => 'update_api_4', 'data[JSON]' => $admin_data]);
                        admin_update_api_settings($admin_data);
                        break;
                    case '6':
                        $admin_data['p_s'] ??= auto_update_default_settings();
                        admin_data(['step' => 'update_api_4', 'data[JSON]' => $admin_data]);
                        admin_update_api_settings($admin_data);
                        break;
                    default:
                        break;
                }
            }
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'update_api_add_'):
            check_allow('products');
            $str = substr($data, strlen('update_api_add_'));
            $draft = json_decode($admin['data'] ?? '', true) ?: [];
            $legacy_import_list = $admin['step'] === 'update_api_4' && (int) ($draft['update_type'] ?? 0) === 7
                && isset($draft['page_number']) && empty($draft['import_list_ready']);
            if (in_array($admin['step'], ['update_api_category_list', 'update_api_category_destination'], true) || $legacy_import_list) {
                $handled = db_named_lock('api_category_import_admin_' . $fid, 0, function () use ($str, $fid) {
                    admin_api_category_import($str, get_admin($fid));
                    return true;
                });
                if ($handled === null) {
                    alert_admin(['update_api_import_busy'], true);
                }
                break;
            }
            $type_id = (int) ($draft['update_type'] ?? 0);
            $legacy_product_list = $type_id === 4 && isset($draft['page_number']) && empty($draft['product_list_started']);
            if ($admin['step'] === 'update_api_product_list'
                || ($admin['step'] === 'update_api_4' && ($type_id === 3 || $legacy_product_list))) {
                $admin_data = $draft;
                $result_api = $db->get('apis', '*', ['id' => $admin_data['api_id']]);

                $explode = explode('_', $str);
                $type = $explode[0];
                $id = $explode[1];
                switch ($type) {
                    case 'category':
                        $data_file = json_decode(file_get_contents(ROOTPATH . '/temp/' . $fid . '.json'), true);
                        $name_category = catalog_name($data_file[$id] ?? '', 130);

                        if ($name_category !== '' && !catalog_by_name('categories', $name_category, ['category_id' => null], 'id')) {
                            $admin_data['category_id'] = $id;
                            admin_data(['step' => 'update_api_5', 'data[JSON]' => $admin_data]);
                            edt_admin(['update_api_add_category_1'], ['type_add_category']);
                            alert_admin(['none']);
                        } else {
                            alert_admin(['update_api_product_error_1']);
                        }
                        break;
                    case 'sub-category':

                        break;
                    case 'page':
                        $page_number = $id;

                        $data_file = json_decode(file_get_contents(ROOTPATH . '/temp/' . $fid . '.json'), true);
                        $admin_data['page_number'] = $id;
                        admin_data(['data[JSON]' => $admin_data]);
                        edt_admin(['update_api_2'], ['update_api_select_product', $data_file, 'category', $page_number]);
                        break;
                    case 'page2':
                        $page_number = $id;

                        $data_file = json_decode(file_get_contents(ROOTPATH . '/temp/' . $fid . '.json'), true);
                        $admin_data['page_number'] = $id;
                        admin_data(['data[JSON]' => $admin_data]);
                        edt_admin(['update_api_2'], ['update_api_select_product', $data_file, 'sub_category', $page_number]);
                        break;
                    case 'page3':
                        $page_number = $id;

                        $data_file = json_decode(file_get_contents(ROOTPATH . '/temp/' . $fid . '.json'), true);
                        $admin_data['page_number'] = $id;
                        admin_data(['data[JSON]' => $admin_data]);
                        edt_admin(['update_api_2'], ['update_api_select_product', $data_file, 'product', $page_number]);
                        break;
                    case 'product':
                        $categories = admin_update_api_parent_categories();
                        $admin_data['page_number_2'] = 1;
                        $admin_data['product_id'] = $id;
                        admin_data(['step' => 'update_api_6', 'data[JSON]' => $admin_data]);
                        edt_admin(['update_api_2'], ['update_api_select_product', $categories, 'product', 1]);
                        break;
                    default:
                        break;
                }
            } elseif ($admin['step'] == 'update_api_6') {
                $admin_data = json_decode($admin['data'], true);
                $result_api = $db->get('apis', '*', ['id' => $admin_data['api_id']]);

                $explode = explode('_', $str);
                $type = $explode[0];
                $id = $explode[1];
                switch ($type) {
                    case 'category':
                        break;
                    case 'sub-category':
                        $data_file = json_decode(file_get_contents(ROOTPATH . '/temp/' . $fid . '.json'), true);

                        $category_id = $id;

                        $id = $admin_data['category_id'];


                        $name_category = catalog_name($data_file[$id] ?? '', 130);
                        $text_en = js($name_category);
                        if ($name_category !== '' && !catalog_by_name('categories', $name_category, ['category_id' => $category_id], 'id')) {

                            $ordering = (int) $db->max('categories', 'ordering', ['category_id' => $category_id]);
                            $ordering += 1;
                            $in_data = [
                                'name' => $text_en,
                                'category_id' => $category_id,
                                'status' => 1,
                                'ordering' => $ordering,
                            ];
                            $db->insert('categories', $in_data);
                            if ($db->id()) {
                                unset($data_file[$id]);
                                edt_admin(['update_api_2'], ['update_api_select_product', $data_file, 'category', $admin_data['page_number'] ?? 1]);

                                file_put_contents(ROOTPATH . '/temp/' . $fid . '.json', json_encode($data_file));
                                admin_data(['step' => 'update_api_4', 'data[JSON]' => $admin_data]);
                                alert_admin(['update_api_product_ok'], true);
                            }
                        } else {
                            alert_admin(['update_api_product_error_1'], true);
                        }
                        break;
                    case 'page':
                        break;
                    case 'page2':
                        $categories = admin_update_api_parent_categories();
                        $admin_data['page_number_2'] = $id;
                        admin_data(['data[JSON]' => $admin_data]);
                        edt_admin(['update_api_2'], ['update_api_select_product', $categories, 'sub_category', $id]);
                        break;
                    case 'page3':
                        $categories = admin_update_api_parent_categories();
                        $admin_data['page_number_2'] = $id;
                        admin_data(['data[JSON]' => $admin_data]);
                        edt_admin(['update_api_2'], ['update_api_select_product', $categories, 'product', $id]);
                        break;
                    case 'product':
                        if ($db->has('categories', ['category_id' => $id])) {
                            $categories = admin_update_api_parent_categories($id);
                            $admin_data['page_number_3'] = 1;
                            $admin_data['category_id'] = $id;
                            admin_data(['step' => 'update_api_7', 'data[JSON]' => $admin_data]);
                            edt_admin(['update_api_2'], ['update_api_select_product', $categories, 'product', 1]);
                        } else {
                            $currency = require_supplier_price_currency((int) $admin_data['api_id'], $admin_data['p_s'] ?? []);
                            if ($currency === null) {
                                break;
                            }
                            $p_s = $admin_data['p_s'];
                            $data_file = json_decode(file_get_contents(ROOTPATH . '/temp/' . $fid . '.json'), true);

                            $services = $api->services($result_api);

                            $true = false;
                            $usd_rate = $settings['usd_rate'];
                            foreach ($services['data'] as $row) {
                                if ($row['service'] == $admin_data['product_id']) {
                                    $name_product = catalog_name($row['name'], 130);

                                    if ($name_product !== '' && !catalog_by_name('products', $name_product, ['service' => $row['service'], 'api' => $result_api['name'], 'category_id' => $id], 'id')) {
                                        $pricing = supplier_product_prices($row['rate'] ?? null, $p_s, $currency, $usd_rate);
                                        if ($pricing === null) {
                                            $true = false;
                                            break;
                                        }
                                        $row['_pricing'] = $pricing;
                                        $product = $row;
                                        $true = true;
                                    } else {
                                        $true = false;
                                    }
                                    break;
                                } else {
                                    $true = false;
                                }
                            }

                            if ($true) {
                                $name_product = catalog_name($product['name'], 130);
                                $text_en = js($name_product);

                                $ordering = (int) $db->max('products', 'ordering', ['category_id' => $id]);
                                $ordering += 1;

                                $min = $product['min'];
                                $max = $product['max'];
                                $desc = removeWhiteSpace($product['desc'] ?? '');
                                $ser_id = $product['service'];

                                $product_type = 'default';
                                if (isset($product['type']) && !empty($product['type'])) {
                                    $api_type = strtolower(trim($product['type']));
                                    if (in_array($api_type, ['default', 'custom_comments', 'package'])) {
                                        $product_type = $api_type;
                                    }
                                }

                                $db->insert('products', [
                                    'name' => $text_en,
                                    'min' => $min,
                                    'max' => $max,
                                    'info' => $desc,
                                    'api' => $result_api['name'],
                                    'service' => $ser_id,
                                    'category_id' => $id,
                                    'ordering' => $ordering,
                                    'type' => $product_type,
                                ] + $product['_pricing']);
                                if ($db->id()) {
                                    unset($data_file[$ser_id]);
                                    admin_data(['step' => 'update_api_product_list', 'data[JSON]' => $admin_data]);
                                    edt_admin(['update_api_2'], ['update_api_select_product', $data_file, 'product', $admin_data['page_number']]);
                                    file_put_contents(ROOTPATH . '/temp/' . $fid . '.json', json_encode($data_file));

                                    alert_admin(['update_api_product_ok'], true);
                                } else {

                                    alert_admin(['update_api_product_nok'], true);
                                }
                            } else {
                                alert_admin(['update_api_product_error_1']);
                            }
                        }
                        break;
                    default:
                        break;
                }
            } elseif ($admin['step'] == 'update_api_7') {
                $admin_data = json_decode($admin['data'], true);
                $result_api = $db->get('apis', '*', ['id' => $admin_data['api_id']]);

                $explode = explode('_', $str);
                $type = $explode[0];
                $id = $explode[1];

                switch ($type) {
                    case 'page3':
                        $categories = admin_update_api_parent_categories((int) $admin_data['category_id']);
                        $admin_data['page_number_3'] = $id;
                        admin_data(['data[JSON]' => $admin_data]);
                        edt_admin(['update_api_2'], ['update_api_select_product', $categories, 'product', $id]);
                        break;
                    case 'product':
                        $currency = require_supplier_price_currency((int) $admin_data['api_id'], $admin_data['p_s'] ?? []);
                        if ($currency === null) {
                            break;
                        }
                        $p_s = $admin_data['p_s'];
                        $data_file = json_decode(file_get_contents(ROOTPATH . '/temp/' . $fid . '.json'), true);

                        $services = $api->services($result_api);

                        $true = false;
                        $usd_rate = $settings['usd_rate'];
                        foreach ($services['data'] as $row) {
                            if ($row['service'] == $admin_data['product_id']) {
                                $name_product = catalog_name($row['name'], 130);

                                if ($name_product !== '' && !catalog_by_name('products', $name_product, ['service' => $row['service'], 'api' => $result_api['name'], 'category_id' => $id], 'id')) {
                                    $pricing = supplier_product_prices($row['rate'] ?? null, $p_s, $currency, $usd_rate);
                                    if ($pricing === null) {
                                        $true = false;
                                        break;
                                    }
                                    $row['_pricing'] = $pricing;
                                    $product = $row;
                                    $true = true;
                                } else {
                                    $true = false;
                                }
                                break;
                            } else {
                                $true = false;
                            }
                        }

                        if ($true) {
                            $name_product = catalog_name($product['name'], 130);
                            $text_en = js($name_product);

                            $ordering = (int) $db->max('products', 'ordering', ['category_id' => $id]);
                            $ordering += 1;

                            $min = $product['min'];
                            $max = $product['max'];
                            $desc = removeWhiteSpace($product['desc'] ?? '');
                            $ser_id = $product['service'];

                            $product_type = 'default';
                            if (isset($product['type']) && !empty($product['type'])) {
                                $api_type = strtolower(trim($product['type']));
                                if (in_array($api_type, ['default', 'custom_comments', 'package'])) {
                                    $product_type = $api_type;
                                }
                            }

                            $db->insert('products', [
                                'name' => $text_en,
                                'min' => $min,
                                'max' => $max,
                                'info' => $desc,
                                'api' => $result_api['name'],
                                'service' => $ser_id,
                                'category_id' => $id,
                                'ordering' => $ordering,
                                'type' => $product_type,
                            ] + $product['_pricing']);
                            if ($db->id()) {
                                unset($data_file[$ser_id]);
                                admin_data(['step' => 'update_api_product_list', 'data[JSON]' => $admin_data]);
                                edt_admin(['update_api_2'], ['update_api_select_product', $data_file, 'product', $admin_data['page_number']]);
                                file_put_contents(ROOTPATH . '/temp/' . $fid . '.json', json_encode($data_file));

                                alert_admin(['update_api_product_ok'], true);
                            } else {
                                alert_admin(['update_api_product_nok'], true);
                            }
                        } else {
                            alert_admin(['update_api_product_error_1'], true);
                        }
                        break;
                }
            }
            break;
        case text_starts_with($data, 'add_api_'):
            check_allow('products');
            $str = str_replace('add_api_', '', $data);
            if ($admin['step'] == 'update_api_5') {
                $admin_data = json_decode($admin['data'], true);
                $data_file = json_decode(file_get_contents(ROOTPATH . '/temp/' . $fid . '.json'), true);

                switch ($str) {
                    case 'category':
                        $id = $admin_data['category_id'];
                        $name_category = catalog_name($data_file[$id] ?? '', 130);
                        $text_en = js($name_category);
                        if ($name_category !== '' && !catalog_by_name('categories', $name_category, ['category_id' => null], 'id')) {

                            $ordering = (int) $db->max('categories', 'ordering', ['category_id' => null]);
                            $ordering += 1;
                            $in_data = [
                                'name' => $text_en,
                                'category_id' => null,
                                'status' => 1,
                                'ordering' => $ordering,
                            ];
                            $db->insert('categories', $in_data);
                            if ($db->id()) {
                                unset($data_file[$id]);
                                edt_admin(['update_api_2'], ['update_api_select_product', $data_file, 'category', $admin_data['page_number']]);

                                file_put_contents(ROOTPATH . '/temp/' . $fid . '.json', json_encode($data_file));
                                admin_data(['step' => 'update_api_4', 'data[JSON]' => $admin_data]);
                                alert_admin(['update_api_product_ok'], true);
                            }
                        } else {
                            alert_admin(['update_api_product_error_1'], true);
                        }
                        break;
                    case 'sub_category':
                        $categories = admin_update_api_parent_categories();
                        $admin_data['page_number_2'] = 1;
                        admin_data(['step' => 'update_api_6', 'data[JSON]' => $admin_data]);
                        edt_admin(['update_api_2'], ['update_api_select_product', $categories, 'sub_category', 1]);
                        break;
                    case 'cancel':
                        admin_data(['step' => 'update_api_4', 'data[JSON]' => $admin_data]);
                        edt_admin(['update_api_2'], ['update_api_select_product', $data_file, 'category', $admin_data['page_number'] ?? 1]);
                        break;
                }
            }
            alert_admin(['none']);
            break;
        case 'rate_toggle_usdauto':
            $cur = get_option('usd_rate_mode', 'manual');
            update_option('usd_rate_mode', $cur === 'auto' ? 'manual' : 'auto');
            render_rate_panel($message_id);
            alert_admin(['none']);
            break;
        case 'rate_toggle_starzauto':
            $new_starzauto = get_option('auto_starz_rate', 0) ? 0 : 1;
            update_option('auto_starz_rate', $new_starzauto);
            if ($new_starzauto) {
                $starz_usd = (float) get_option('starz_rate_usd', 0);
                $usd_rate  = (float) get_option('usd_rate', 0);
                if ($starz_usd > 0 && $usd_rate > 0) {
                    update_option('starz_rate', round($starz_usd * $usd_rate));
                }
            }
            render_rate_panel($message_id);
            alert_admin(['none']);
            break;

        case 'rate_fetch_now':
            $new_rate = refresh_usd_rate();
            if ($new_rate > 0) {
                render_rate_panel($message_id);
                alert_admin(['usd_rate_updated', $new_rate], true);
            } else {
                alert_admin(['usd_rate_update_failed'], true);
            }
            break;

        case 'rate_set_usd':
            admin_data(['step' => 'rate_input', 'data[JSON]' => ['field' => 'usd', 'msgid' => $message_id]]);
            edt_admin(['rate_ask_usd', nformat(get_option('usd_rate', 0), 4)], ['rate_prompt_back'], $message_id);
            alert_admin(['none']);
            break;

        case 'rate_set_starz':
            admin_data(['step' => 'rate_input', 'data[JSON]' => ['field' => 'starz', 'msgid' => $message_id]]);
            edt_admin(['rate_ask_starz', nformat(get_option('starz_rate', 0), 4)], ['rate_prompt_back'], $message_id);
            alert_admin(['none']);
            break;

        case 'rate_set_starz_usd':
            admin_data(['step' => 'rate_input', 'data[JSON]' => ['field' => 'starz_usd', 'msgid' => $message_id]]);
            edt_admin(['rate_ask_starz_usd', nformat(get_option('starz_rate_usd', 0), 8)], ['rate_prompt_back'], $message_id);
            alert_admin(['none']);
            break;

        case 'rate_set_interval':
            admin_data(['step' => 'rate_input', 'data[JSON]' => ['field' => 'interval', 'msgid' => $message_id]]);
            edt_admin(['rate_ask_interval', (int) get_option('usd_rate_interval', 60)], ['rate_prompt_back'], $message_id);
            alert_admin(['none']);
            break;

        case 'rate_back':
            admin_step('payments');
            render_rate_panel($message_id);
            alert_admin(['none']);
            break;

        case 'admin_add_product_confirm':
            check_allow('products');
            if ($admin['step'] === 'add_product_confirm') {
                $admin_data = json_decode($admin['data'], true);
                $pending = $admin_data['pending'] ?? null;
                if ($pending) {
                    $ordering = (int) $db->max('products', 'ordering', ['category_id' => $pending['category_id']]);
                    $ordering += 1;
                    $name = catalog_name(catalog_display_name($pending['name'] ?? ''));
                    if ($name === '') {
                        alert_admin(['catalog_name_required'], true);
                        break;
                    }
                    if (catalog_by_name('products', $name, ['category_id' => $pending['category_id']], 'id')) {
                        alert_admin(['product_add_error_2'], true);
                        break;
                    }
                    $insert_data = $pending;
                    $insert_data['name'] = js($name);
                    $next = $insert_data['next'];
                    $next_variant = $insert_data['next_variant'] ?? 0;
                    unset($insert_data['next'], $insert_data['next_variant']);
                    $insert_data['ordering'] = $ordering;

                    $db->insert('products', $insert_data);
                    $insert_id = $db->id();

                    if ($insert_id) {
                        $admin_data['id'] = $insert_id;
                        unset($admin_data['pending']);

                        $bot->edit_text($fid, $message_id, $media_admin->atext('product_add_confirmed_alert'), ['inline_keyboard' => []]);

                        if ($next === 'type') {
                            admin_data(['step' => 'add_product_type', 'data[JSON]' => $admin_data]);
                            sm_admin(['product_add_type'], ['product_service_type_panel']);
                        } else {
                            $btn = $db->get('categories', '*', ['id' => $pending['category_id']]);
                            $name_show = json_decode($insert_data['name']);
                            admin_data(['step' => 'add_product_6', 'data[JSON]' => $admin_data]);
                            sm_admin(['product_add_5', $btn['id'], $name_show, $insert_data['price'], $insert_data['min'], $insert_data['max']], ['skip_back_panel', $next_variant]);
                        }
                        alert_admin(['product_add_confirmed_alert'], true);
                    } else {
                        $bot->edit_text($fid, $message_id, $media_admin->atext('product_add_error_1'), ['inline_keyboard' => []]);
                        alert_admin(['product_add_error_1'], true);
                    }
                } else {
                    $bot->edit_text($fid, $message_id, $media_admin->atext('product_preview_expired'), ['inline_keyboard' => []]);
                    alert_admin(['none']);
                }
            } else {
                $bot->edit_text($fid, $message_id, $media_admin->atext('product_preview_expired'), ['inline_keyboard' => []]);
                alert_admin(['none']);
            }
            break;

        case 'admin_add_product_retry':
            check_allow('products');
            if ($admin['step'] === 'add_product_confirm') {
                $admin_data = json_decode($admin['data'], true);
                unset($admin_data['pending']);

                if (empty($admin_data['api'])) {
                    $variant = 0;
                } else {
                    $result_api = $db->get('apis', '*', ['id' => $admin_data['api']]);
                    $variant = ($result_api && $result_api['smart_panel']) ? 1 : 2;
                }

                $bot->edit_text($fid, $message_id, $media_admin->atext('product_add_retry_wait'), ['inline_keyboard' => []]);

                admin_data(['step' => 'add_product_5', 'data[JSON]' => $admin_data]);
                sm_admin(['product_add_4', $variant], ['back_panel']);
            } else {
                $bot->edit_text($fid, $message_id, $media_admin->atext('product_preview_expired'), ['inline_keyboard' => []]);
            }
            alert_admin(['none']);
            break;

        case text_starts_with($data, 'adminupdate_'):
            check_allow('products');
            $str = str_replace('adminupdate_', '', $data);
            $admin_data = json_decode($admin['data'], true);
            if ($admin['step'] == 'update_api_4' && isset($admin_data['p_s'], $admin_data['update_type'])) {
                switch ($str) {
                    case 'next':
                        $p_s = $admin_data['p_s'];
                        $updates_prices = (int) $admin_data['update_type'] !== 6 || !empty($p_s['price']) || !empty($p_s['cost']);
                        $currency = $updates_prices ? require_supplier_price_currency((int) $admin_data['api_id'], $admin_data['p_s'] ?? []) : null;
                        if ($updates_prices && $currency === null) {
                            break;
                        }
                        if (!empty($admin_data['auto'])) {
                            if (!$p_s['name'] && !$updates_prices && !$p_s['min'] && !$p_s['info']) {
                                alert_admin(['auto_update_nothing'], true);
                                break;
                            }
                            if (!empty($admin_data['auto_edit'])) {
                                $rule = $db->get('auto_updates', '*', ['id' => (int) $admin_data['auto_edit']]);
                                if ($rule) {
                                    $p_s['report_empty'] = auto_update_get((int) $rule['api_id'])['settings']['report_empty'];
                                    $db->update('auto_updates', ['settings[JSON]' => $p_s], ['id' => $rule['id']]);
                                }
                                admin_data(['step' => 'update_api_2', 'data[JSON]' => ['api_id' => (int) $admin_data['api_id']]]);
                                auto_update_panel((int) $admin_data['api_id']);
                            } else {
                                unset($p_s['currency'], $p_s['convert']);
                                $admin_data['p_s'] = $p_s;
                                admin_data(['step' => 'update_api_auto_interval', 'data[JSON]' => $admin_data]);
                                edt_admin(['auto_update_interval'], ['auto_update_interval_kb']);
                            }
                            alert_admin(['none']);
                            break;
                        }
                        $result_api = $db->get('apis', '*', ['id' => $admin_data['api_id']]);
                        if (!$result_api) {
                            alert_admin(['not_found_api'], true);
                            break;
                        }
                        $services = $api->services($result_api);
                        if (empty($services['result']) || !is_array($services['data'] ?? null)) {
                            alert_admin(['update_api_import_services_failed'], true);
                            break;
                        }
                        alert_admin(['none']);
                        edt_admin(['update_api_wait']);

                        switch ($admin_data['update_type']) {
                            case '2':

                                $list = [];
                                $products = [];
                                $ids = [];

                                foreach ($services['data'] as $row) {
                                    if ($row['category'] !== '' && !in_array($row['category'], $list, true)) {
                                        $name_category = catalog_name($row['category'], 130);
                                        $id = catalog_by_name('categories', $name_category, [], 'id');
                                        if ($id) {
                                            $list[] = $row['category'];
                                            $ids[$row['category']] = $id;
                                        }
                                    }
                                }
                                $usd_rate = $settings['usd_rate'];
                                foreach ($services['data'] as $row) {
                                    if (in_array($row['category'], $list, true)) {
                                        $name_product = catalog_name($row['name'], 130);
                                        $cate = $ids[$row['category']];

                                        if ($name_product !== '' && !catalog_by_name('products', $name_product, ['service' => $row['service'], 'api' => $result_api['name'], 'category_id' => $cate], 'id')) {
                                            $pricing = supplier_product_prices($row['rate'] ?? null, $p_s, $currency, $usd_rate);
                                            if ($pricing === null) {
                                                continue;
                                            }
                                            $row['_pricing'] = $pricing;
                                            $products[] = $row;
                                        }
                                    }
                                }

                                $add_count = 0;
                                $added_products = [];
                                foreach ($products as $value) {
                                    $name_product = catalog_name($value['name'], 130);
                                    $text_en = js($name_product);
                                    $cate = $ids[$value['category']];

                                    $ordering = (int) $db->max('products', 'ordering', ['category_id' => $cate]);
                                    $ordering += 1;

                                    $price = $value['_pricing']['price'];
                                    $min = $value['min'];
                                    $max = $value['max'];
                                    $info = removeWhiteSpace($value['desc'] ?? '');
                                    $ser_id = $value['service'];

                                    $product_type = 'default';
                                    if (isset($value['type']) && !empty($value['type'])) {
                                        $api_type = strtolower(trim($value['type']));
                                        if (in_array($api_type, ['default', 'custom_comments', 'package'])) {
                                            $product_type = $api_type;
                                        }
                                    }

                                    $db->insert('products', [
                                        'name' => $text_en,
                                        'min' => $min,
                                        'max' => $max,
                                        'info' => $info,
                                        'api' => $result_api['name'],
                                        'service' => $ser_id,
                                        'category_id' => $cate,
                                        'ordering' => $ordering,
                                        'type' => $product_type,
                                    ] + $value['_pricing']);
                                    $insert = $db->id();
                                    if ($insert) {
                                        $add_count += 1;
                                        $added_products[] = [
                                            'name'       => json_decode($text_en),
                                            'service'    => $ser_id,
                                            'cost_price' => (float) $value['_pricing']['cost_price'],
                                            'price'      => (float) $price,
                                            'unit_price' => (float) price_once($min, $max, $price, $product_type),
                                            'price_usd'  => (float) $value['_pricing']['price_usd'],
                                            'min'        => (int) $min,
                                            'max'        => (int) $max,
                                        ];
                                    }
                                }
                                $report_key = save_update_log([
                                    'type' => 2,
                                    'type_label' => $key_admin['update_api_type']['type_2'],
                                    'api' => json_decode($result_api['name']),
                                    'add_count' => $add_count,
                                    'products' => $added_products,
                                ]);
                                admin_update_api_finish((int) $admin_data['api_id'], ['update_api_ok', 2, $add_count]);
                                sm_admin(['update_report_link', 'https://' . $domin . '/update_report.php?k=' . $report_key, 'update']);
                                break;
                            case '4':


                                $list = [];
                                foreach ($services['data'] as $service) {

                                    $name_category = catalog_name($service['name'], 130);
                                    if ($name_category !== '' && !catalog_by_name('products', $name_category, ['api' => $result_api['name']], 'id')) {
                                        $list[$service['service']] = $name_category;
                                    }
                                }
                                $admin_data['page_number'] = 1;
                                $admin_data['product_list_started'] = true;
                                file_put_contents(ROOTPATH . '/temp/' . $fid . '.json', json_encode($list));
                                admin_data(['step' => 'update_api_product_list', 'data[JSON]' => $admin_data]);
                                edt_admin(['update_api_2'], ['update_api_select_product', $list, 'product', 1]);

                                break;
                            case '5':

                                $list = [];
                                $products = [];
                                $ids = [];

                                foreach ($services['data'] as $row) {
                                    if ($row['category'] !== '' && !in_array($row['category'], $list, true)) {
                                        $name_category = catalog_name($row['category'], 130);
                                        $text_en = js($name_category);
                                        $id = catalog_by_name('categories', $name_category, [], 'id');
                                        if ($id) {
                                            $list[] = $row['category'];
                                            $ids[$row['category']] = $id;
                                        } else {
                                            $ordering = (int) $db->max('categories', 'ordering', ['category_id' => null]);
                                            $ordering += 1;

                                            $in_data = [
                                                'name' => $text_en,
                                                'category_id' => null,
                                                'status' => 1,
                                                'ordering' => $ordering,
                                            ];
                                            $db->insert('categories', $in_data);

                                            $id = $db->id();
                                            if ($id) {
                                                $list[] = $row['category'];
                                                $ids[$row['category']] = $id;
                                            }
                                        }
                                    }
                                }
                                $usd_rate = $settings['usd_rate'];
                                foreach ($services['data'] as $row) {
                                    if (in_array($row['category'], $list, true)) {
                                        $name_product = catalog_name($row['name'], 130);
                                        $cate = $ids[$row['category']];

                                        $id = catalog_by_name('products', $name_product, ['service' => $row['service'], 'api' => $result_api['name'], 'category_id' => $cate], 'id');
                                        if ($name_product !== '' && !$id) {
                                            $pricing = supplier_product_prices($row['rate'] ?? null, $p_s, $currency, $usd_rate);
                                            if ($pricing === null) {
                                                continue;
                                            }
                                            $row['_pricing'] = $pricing;
                                            $products[] = $row;
                                        }
                                    }
                                }

                                $add_count = 0;
                                $added_products = [];
                                foreach ($products as $value) {
                                    $name_product = catalog_name($value['name'], 130);
                                    $text_en = js($name_product);
                                    $cate = $ids[$value['category']];

                                    $ordering = (int) $db->max('products', 'ordering', ['category_id' => $cate]);
                                    $ordering += 1;

                                    $price = $value['_pricing']['price'];
                                    $min = $value['min'];
                                    $max = $value['max'];
                                    $info = removeWhiteSpace($value['desc'] ?? '');
                                    $ser_id = $value['service'];

                                    $product_type = 'default';
                                    if (isset($value['type']) && !empty($value['type'])) {
                                        $api_type = strtolower(trim($value['type']));
                                        if (in_array($api_type, ['default', 'custom_comments', 'package'])) {
                                            $product_type = $api_type;
                                        }
                                    }

                                    $db->insert('products', [
                                        'name' => $text_en,
                                        'min' => $min,
                                        'max' => $max,
                                        'info' => $info,
                                        'api' => $result_api['name'],
                                        'service' => $ser_id,
                                        'category_id' => $cate,
                                        'ordering' => $ordering,
                                        'type' => $product_type,
                                    ] + $value['_pricing']);
                                    $insert = $db->id();
                                    if ($insert) {
                                        $add_count += 1;
                                        $added_products[] = [
                                            'name'       => json_decode($text_en),
                                            'service'    => $ser_id,
                                            'cost_price' => (float) $value['_pricing']['cost_price'],
                                            'price'      => (float) $price,
                                            'unit_price' => (float) price_once($min, $max, $price, $product_type),
                                            'price_usd'  => (float) $value['_pricing']['price_usd'],
                                            'min'        => (int) $min,
                                            'max'        => (int) $max,
                                        ];
                                    }
                                }
                                $report_key = save_update_log([
                                    'type' => 5,
                                    'type_label' => $key_admin['update_api_type']['type_5'],
                                    'api' => json_decode($result_api['name']),
                                    'add_count' => $add_count,
                                    'products' => $added_products,
                                ]);
                                admin_update_api_finish((int) $admin_data['api_id'], ['update_api_ok', 2, $add_count]);
                                sm_admin(['update_report_link', 'https://' . $domin . '/update_report.php?k=' . $report_key, 'update']);

                                break;
                            case '6':
                                $res = update_current_products($result_api, $services['data'], $p_s, $currency, $settings['usd_rate']);
                                $add_count = $res['add_count'];
                                $off_count = $res['off_count'];

                                $report_key = save_update_log([
                                    'type' => 6,
                                    'type_label' => $key_admin['update_api_type']['type_6'],
                                    'api' => json_decode($result_api['name']),
                                    'add_count' => $add_count,
                                    'off_count' => $off_count,
                                    'settings' => ['currency' => $currency] + $p_s,
                                    'disabled_products' => $res['disabled'],
                                    'products' => $res['products'],
                                ]);
                                admin_update_api_finish((int) $admin_data['api_id'], ['update_api_ok', 6, $add_count, $off_count]);
                                sm_admin(['update_report_link', 'https://' . $domin . '/update_report.php?k=' . $report_key, 'update']);
                                break;
                            case '7':
                                $file = ROOTPATH . '/temp/' . $fid . '.json';
                                if (!empty($admin_data['import_list_ready']) && is_file($file)) {
                                    $list = json_decode(file_get_contents($file), true) ?: [];
                                } else {
                                    $list = [];
                                    foreach ($services['data'] as $row) {
                                        if ($row['category'] !== '' && !in_array($row['category'], $list, true)) {
                                            $list[] = $row['category'];
                                        }
                                    }
                                    file_put_contents($file, json_encode($list));
                                }
                                $admin_data['page_number'] ??= 1;
                                $admin_data['import_list_ready'] = true;
                                admin_data(['step' => 'update_api_category_list', 'data[JSON]' => $admin_data]);
                                edt_admin([$list ? 'update_api_import_category' : 'update_api_import_no_categories'], ['update_api_select_product', $list, 'import_category', $admin_data['page_number']]);
                                break;
                        }
                        break;
                    case 'name':
                    case 'price':
                    case 'convert_usd':
                    case 'cost':
                    case 'min':
                    case 'info':
                        $p_s = $admin_data['p_s'];
                        if ($str === 'cost' && !empty($p_s['price'])) {
                            alert_admin(['update_api_cost_with_price'], true);
                            break;
                        }
                        $p_s[$str] = empty($p_s[$str] ?? ($str === 'convert_usd' ? 1 : 0)) ? 1 : 0;
                        if ($str === 'convert_usd') {
                            $p_s['round_usd'] ??= 0;
                        }

                        $admin_data['p_s'] = $p_s;
                        admin_data(['data[JSON]' => $admin_data]);
                        edk_admin(['update_api_product_settings', $admin_data['update_type'], $p_s, $admin_data['api_id']]);
                        alert_admin(['none']);
                        break;
                    case 'price_type':
                        $p_s = $admin_data['p_s'];
                        $p_s[$str] = (!isset($p_s[$str]) || $p_s[$str] == 1) ? 2 : 1;

                        $admin_data['p_s'] = $p_s;
                        admin_data(['data[JSON]' => $admin_data]);
                        edk_admin(['update_api_product_settings', $admin_data['update_type'], $p_s, $admin_data['api_id']]);
                        alert_admin(['none']);
                        break;
                    case 'up':
                        $r = sm_admin(['error_add_products_auto_2'], ['update_api_input_back'])['result']['message_id'];
                        $admin_data['msgid1'] = $message_id;
                        $admin_data['msgid2'] = $r;
                        $admin_data['type'] = 'up';
                        admin_data(['step' => 'update_api_41', 'data[JSON]' => $admin_data]);
                        alert_admin(['none']);
                        break;
                    case 'round':
                        $r = sm_admin(['error_add_products_auto_3'], ['update_api_input_back'])['result']['message_id'];
                        $admin_data['msgid1'] = $message_id;
                        $admin_data['msgid2'] = $r;
                        $admin_data['type'] = 'round';
                        admin_data(['step' => 'update_api_41', 'data[JSON]' => $admin_data]);
                        alert_admin(['none']);
                        break;
                    case 'list':
                        $p_s = $admin_data['p_s'];
                        edk_admin(['update_api_product_settings', 6, $p_s, $admin_data['api_id']]);
                        alert_admin(['none']);
                        break;
                }
            }
            break;
        case text_starts_with($data, 'adminchkey_'):
            $str = str_replace('adminchkey_', '', $data);
            if ($admin['step'] == 'products') {
                switch ($str) {
                    case 'update_row':
                        edt_admin(['display_product'], ['display_products']);
                        break;
                    case 'sort_product_by':
                        admin_data(['data[JSON]' => ['type' => 'product']]);
                        edt_admin(['sort_by'], ['sort_by', 'product']);
                        break;
                    case 'sort_category_by':
                        admin_data(['data[JSON]' => ['type' => 'category']]);
                        edt_admin(['sort_by'], ['sort_by', 'category']);
                        break;
                    case 'sort_under_by':
                        admin_data(['data[JSON]' => ['type' => 'sub']]);
                        edt_admin(['sort_by'], ['sort_by', 'sub']);
                        break;
                    case 'sort_category':
                        admin_data(['data[JSON]' => ['type' => 'category']]);
                        edt_admin(['order_by'], ['order_by']);
                        break;
                    case 'sort_under':
                        admin_data(['data[JSON]' => ['type' => 'sub']]);
                        edt_admin(['order_by'], ['order_by']);
                        break;
                    case 'sort_product':
                        admin_data(['data[JSON]' => ['type' => 'product']]);
                        edt_admin(['order_by'], ['order_by']);
                        break;
                    case 'row_product':
                        admin_data(['step' => 'display_product_1', 'data[JSON]' => ['type' => $str, 'msgid' => $message_id]]);
                        edt_admin(['row_settings']);
                        break;
                    case 'row_under':
                        admin_data(['step' => 'display_product_1', 'data[JSON]' => ['type' => $str, 'msgid' => $message_id]]);
                        edt_admin(['row_settings']);
                        break;
                    case 'row_category':
                        admin_data(['step' => 'display_product_1', 'data[JSON]' => ['type' => $str, 'msgid' => $message_id]]);
                        edt_admin(['row_settings']);
                        break;
                    case 'page_product':
                        admin_data(['step' => 'display_product_1', 'data[JSON]' => ['type' => $str, 'msgid' => $message_id]]);
                        edt_admin(['page_settings', PRODUCT_PAGE_MAX]);
                        break;
                    case 'page_under':
                        admin_data(['step' => 'display_product_1', 'data[JSON]' => ['type' => $str, 'msgid' => $message_id]]);
                        edt_admin(['page_settings']);
                        break;
                    case 'page_category':
                        admin_data(['step' => 'display_product_1', 'data[JSON]' => ['type' => $str, 'msgid' => $message_id]]);
                        edt_admin(['page_settings']);
                        break;
                }
            }
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'adminch2_key_'):
            $str = str_replace('adminch2_key_', '', $data);
            $admin_data = json_decode($admin['data'], true);
            $type = $admin_data['type'];
            if ($str == 'back') {
                edt_admin(['display_product'], ['display_products', true]);
            } else {
                switch ($type) {
                    case 'category':
                        $category = json_decode($settings['display_category'], true);
                        switch ($str) {
                            case 'id':
                            case 'name':
                            case 'ordering':
                                $category['sort_by'] = $str;
                                break;
                            case 'ASC':
                            case 'DESC':
                                $category['sort'] = $str;
                                break;
                        }
                        update_option('display_category', js($category));
                        edt_admin(['display_product'], ['display_products', true]);
                        break;
                    case 'sub':
                        $category = json_decode($settings['display_sub_category'], true);
                        switch ($str) {
                            case 'id':
                            case 'name':
                            case 'ordering':
                                $category['sort_by'] = $str;
                                break;
                            case 'ASC':
                            case 'DESC':
                                $category['sort'] = $str;
                                break;
                        }
                        update_option('display_sub_category', js($category));
                        edt_admin(['display_product'], ['display_products', true]);
                        break;
                    case 'product':
                        $category = json_decode($settings['display_products'], true);
                        switch ($str) {
                            case 'id':
                            case 'name':
                            case 'ordering':
                            case 'price':
                                $category['sort_by'] = $str;
                                break;
                            case 'ASC':
                            case 'DESC':
                                $category['sort'] = $str;
                                break;
                        }
                        update_option('display_products', js($category));
                        edt_admin(['display_product'], ['display_products', true]);
                        break;
                }
            }
            break;
        case text_starts_with($data, 'admincsort_'):
            $ex = explode('_', str_replace('admincsort_', '', $data));
            $action = $ex[0];
            $id = (int) ($ex[1] ?? 0);
            $value = $ex[2] ?? null;

            if (!$db->has('categories', ['id' => $id])) {
                alert_admin(['category_add_error_2']);
                break;
            }
            $type = custom_sort_type($id);

            if ($action == 'row') {
                $admin_data = json_decode($admin['data'], true) ?: [];
                $prompt = sm_admin(['custom_sort_row', $key_admin['back_admin_before']]);
                $admin_data['csort'] = [
                    'id' => $id,
                    'msgid' => $message_id,
                    'prompt' => $prompt['result']['message_id'] ?? null,
                    'step' => $admin['step'],
                ];
                admin_data(['step' => 'custom_sort_row', 'data[JSON]' => $admin_data]);
                alert_admin(['none']);
                break;
            }

            if ($action == 'reset') {
                $display_keys = ['sort_by' => 1, 'sort' => 1, 'row' => 1];
                if (!array_intersect_key(get_category_settings($id), $display_keys)) {
                    alert_admin(['none']);
                    break;
                }
                foreach (array_keys($display_keys) as $setting_key) {
                    set_category_setting($id, $setting_key, null);
                }
                $panel = custom_sort_panel($id);
                edt_admin($panel['text'], $panel['keyboard']);
                alert_admin(['none']);
                break;
            }

            $item = array_intersect_key(get_category_settings($id), ['sort_by' => 1, 'sort' => 1]);
            $before = $item;

            switch ($action) {
                case 'by':
                    if (in_array($value, custom_sort_options($type), true)) {
                        if (($item['sort_by'] ?? null) === $value) {
                            unset($item['sort_by']);
                        } else {
                            $item['sort_by'] = $value;
                        }
                    }
                    break;
                case 'ord':
                    if (in_array($value, ['ASC', 'DESC'], true)) {
                        if (($item['sort'] ?? null) === $value) {
                            unset($item['sort']);
                        } else {
                            $item['sort'] = $value;
                        }
                    }
                    break;
            }

            if ($item === $before) {
                alert_admin(['none']);
                break;
            }
            # only sort keys are touched, other category settings stay as they are
            set_category_setting($id, 'sort_by', $item['sort_by'] ?? null);
            set_category_setting($id, 'sort', $item['sort'] ?? null);

            $panel = custom_sort_panel($id);
            edt_admin($panel['text'], $panel['keyboard']);
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'adminoffpanel_'):
            # on/off list of categories and products; every button carries its parent and page (…_status_{id}_{parent}_{offset}), so the list is drawn again from the database
            $str = str_replace('adminoffpanel_', '', $data);
            $ex = explode('_', $str);
            $type = $ex['0'];
            $type_2 = $ex['1'] ?? '';
            switch ($type . '_' . $type_2) {
                case 'category_show':
                    $id = $ex['2'];
                    if ($db->has('categories', ['category_id' => $id])) {
                        status_panel_edit('category', $id, 0);
                    } elseif ($db->has('products', ['category_id' => $id])) {
                        status_panel_edit('product', $id, 0);
                    } else {
                        alert_user(['not_found']);
                        break;
                    }
                    alert_admin(['none']);
                    break;
                case 'category_page':
                case 'product_page':
                    status_panel_edit($type, $ex['2'], (int) $ex['3']);
                    alert_admin(['none']);
                    break;
                case 'category_back':
                    $categoryResult = $db->get('categories', ['id', 'category_id'], ['id' => $ex['2']]);
                    if ($categoryResult) {
                        status_panel_edit('category', $categoryResult['category_id'], category_list_offset($categoryResult));
                    } else {
                        alert_user(['not_found']);
                        break;
                    }
                    alert_admin(['none']);
                    break;
                case 'category_status':
                case 'product_status':
                    $table = $type == 'category' ? 'categories' : 'products';
                    $id = $ex['2'];
                    $row = $db->get($table, ['status', 'category_id'], ['id' => $id]);
                    if (!$row) {
                        alert_user(['not_found']);
                        break;
                    }
                    $of = $row['status'] == 1 ? 0 : 1;
                    $db->update($table, ['status' => $of], ['id' => $id]);
                    alert_admin([$of ? 'status_on' : 'status_off']);
                    # a button made before this update has no parent/page: draw the first page of the parent list
                    status_panel_edit($type, $ex['3'] ?? $row['category_id'], (int) ($ex['4'] ?? 0));
                    break;
                default:
                    alert_admin(['none']);
                    break;
            }
            break;
        case text_starts_with($data, 'ch_detail_'):
            $ch_key = str_replace('ch_detail_', '', $data);
            $ch_val = get_option($ch_key, 0);
            
            $name = null;
            
            if($ch_val != 0){
                if ($ch_key == 'channel_main') {
                    $tx = '@' . $ch_val;
                    $g = $bot->bot('GetChat', ['chat_id' => $tx]);
                    if ($g['result']['type'] == 'channel') {
                        $name = $g['result']['title'];
                    } else {
                        $name = null;
                    }
                }else{
                    # "chat_id:topic_id" = a topic of a group
                    [$tg_chat, $tg_thread] = chat_target($ch_val);
                    $g = $bot->bot('GetChat', ['chat_id' => $tg_chat]);
                    $name = $g['result']['title'] ?? $g['result']['first_name'] ?? null;
                    if ($name !== null && $tg_thread) {
                        $name .= $media_admin->atext('topic_suffix', $tg_thread);
                    }
                }
            }
            edt_admin(['ch_detail_text', $ch_key, $ch_val,$name], ['ch_detail_panel', $ch_key, !empty($ch_val) && $ch_val != '0']);
            alert_admin(['none']);
            break;

        case 'ch_panel':
            admin_step('ch_idle');
            edt_admin(['channels_panel'], ['channels_panel']);
            alert_admin(['none']);
            break;

        case text_starts_with($data, 'ch_set_'):
            $ch_key = str_replace('ch_set_', '', $data);
            admin_data(['step' => 'ch_set', 'data[JSON]' => ['key' => $ch_key, 'msgid' => $message_id]]);
            edt_admin(['ch_set_prompt', $ch_key], ['ch_cancel']);
            alert_admin(['none']);
            break;

        case text_starts_with($data, 'ch_del_'):
            $ch_key = str_replace('ch_del_', '', $data);
            update_option($ch_key, 0);
            edt_admin(['channels_panel'], ['channels_panel']);
            alert_admin(['ch_deleted']);
            break;

        case 'ch_lock':
            admin_step('ch_idle');
            $lock_arr = lock_channels();
            edt_admin(['ch_lock_panel', $lock_arr], ['channel_lock_panel', $lock_arr]);
            alert_admin(['none']);
            break;

        case text_starts_with($data, 'ch_lock_del_'):
            lock_remove(str_replace('ch_lock_del_', '', $data));
            $lock_arr = lock_channels();
            edt_admin(['ch_lock_panel', $lock_arr], ['channel_lock_panel', $lock_arr]);
            alert_admin(['ch_deleted']);
            break;

        case 'ch_lock_add':
            admin_data(['step' => 'ch_lock_set', 'data[JSON]' => ['msgid' => $message_id]]);
            edt_admin(['ch_lock_add_prompt'], ['ch_lock_add_kb']);
            alert_admin(['none']);
            break;

        case 'ch_lock_pickgroup':
            check_allow('channels');
            edt_admin(['ch_lock_pick'], ['ch_lock_pick_kb', group_list()]);
            alert_admin(['none']);
            break;

        case text_starts_with($data, 'ch_lock_pick_'):
            check_allow('channels');
            $candidate = lock_candidate(str_replace('ch_lock_pick_', '', $data));
            if ($candidate['ok']) {
                lock_continue($candidate, $message_id);
                alert_admin(['none']);
            } else {
                alert_admin([$candidate['error']], true);
            }
            break;

        case 'ch_lock_linkauto':
            check_allow('channels');
            $link_data = json_decode($admin['data'], true);
            if ($admin['step'] == 'ch_lock_link' && !empty($link_data['chat']['id'])) {
                $r = $bot->bot('createChatInviteLink', ['chat_id' => $link_data['chat']['id'], 'name' => 'forced-join']);
                $link = $r['result']['invite_link'] ?? null;
                if ($link) {
                    $link_data['link'] = $link;
                    admin_data(['data[JSON]' => $link_data]);
                    edt_admin(['ch_lock_link_confirm', $link_data['chat']['title'], $link], ['ch_lock_link_confirm_kb']);
                    alert_admin(['none']);
                } else {
                    alert_admin(['error_lock_autolink', (string) ($r['desc'] ?? '')], true);
                }
            } else {
                alert_admin(['none']);
            }
            break;

        case 'ch_lock_linkok':
            check_allow('channels');
            $link_data = json_decode($admin['data'], true);
            if ($admin['step'] == 'ch_lock_link' && !empty($link_data['chat']['id']) && !empty($link_data['link'])) {
                lock_add_entry($link_data['chat'], $link_data['link']);
                admin_step('ch_idle');
                $lock_arr = lock_channels();
                edt_admin(['ch_lock_panel', $lock_arr], ['channel_lock_panel', $lock_arr]);
                alert_admin(['ch_saved']);
            } else {
                alert_admin(['none']);
            }
            break;

        case 'sendall_stats_close':
            check_allow('sendall');
            $bot->delete_msg($fid, $message_id);
            alert_admin(['none']);
            break;

        case text_starts_with($data, 'sendall_audience_'):
            check_allow('sendall');
            $draft = json_decode($admin['data'], true) ?: [];
            if ($astep !== 'sendall_audience' || ($draft['msgid'] ?? null) !== $message_id) {
                alert_admin(['none']);
                break;
            }

            if ($data === 'sendall_audience_stats') {
                alert_admin(['none']);
                show_broadcast_audience_stats($draft['audience']);
                break;
            }

            $picker = ['user_id' => $fid, 'step' => 'sendall_audience', 'data' => $admin['data']];
            if ($data === 'sendall_audience_cancel') {
                if ($db->update('admins', ['step' => 'sendall', 'data' => 'none'], $picker)->rowCount()) {
                    $bot->delete_msg($fid, $message_id);
                    show_broadcast_panel();
                }
            } elseif ($data === 'sendall_audience_next') {
                if (!isset(broadcast_filter_options()['activity'][$draft['audience']['activity'] ?? ''])) {
                    alert_admin(['sendall_activity_required'], true);
                    break;
                }
                if (broadcast_recipient_query($draft['audience'], null, 1)->fetchColumn() === false) {
                    alert_admin(['sendall_audience_empty'], true);
                    show_broadcast_audience($draft, $message_id);
                    break;
                }
                if ($db->update('admins', ['step' => $draft['mode'], 'data[JSON]' => ['audience' => $draft['audience']]], $picker)->rowCount()) {
                    $bot->delete_msg($fid, $message_id);
                    prompt_broadcast_content($draft);
                }
            } else {
                [, , $filter, $value] = explode('_', $data, 4) + [2 => '', 3 => ''];
                if (isset(broadcast_filter_options()[$filter][$value]) && ($draft['audience'][$filter] ?? null) !== $value) {
                    $draft['audience'] = [$filter => $value];
                    if ($db->update('admins', ['data[JSON]' => $draft], $picker)->rowCount()) {
                        show_broadcast_audience($draft, $message_id);
                    }
                }
            }
            alert_admin(['none']);
            break;

        case 'sendall_album_send':
        case 'sendall_album_cancel':
        case 'sendall_fwd_album_send':
        case 'sendall_fwd_album_cancel':
            check_allow('sendall');
            $forward = text_starts_with($data, 'sendall_fwd_');
            $album = json_decode($admin['data'], true) ?: [];
            if ($astep !== ($forward ? 'sendall_fwd_album' : 'sendall_album') || ($album['msgid'] ?? null) !== $message_id) {
                alert_admin(['none']);
                break;
            }

            $audience = $album['audience'] ?? [];
            if ($data === 'sendall_album_cancel' || $data === 'sendall_fwd_album_cancel') {
                $mode = $forward ? 'sendall_3' : 'sendall_2';
                admin_data(['step' => $mode, 'data[JSON]' => ['audience' => $audience]]);
                edt_admin(['sendall_album_cancelled'], null, $message_id);
                prompt_broadcast_content(['mode' => $mode, 'audience' => $audience]);
            } else {
                if ($forward) {
                    $info = ['message_ids' => $album['message_ids'], 'from_chat' => $album['from_chat']];
                    $confirmation = ['sendall_fwd_album_added', count($album['message_ids'])];
                } elseif (count($album['files']) > 1) {
                    $info = ['send' => 'sendmediagroup', 'files' => $album['files'], 'caption' => $album['caption']];
                    $confirmation = ['sendall_album_added', count($album['files'])];
                } else {
                    $file = $album['files'][0];
                    $info = ['send' => 'sendphoto', 'file_id' => $file['file_id'], 'type_file' => 'photo',
                        'content' => $file['content'] ?? ['caption' => $album['caption']]];
                    $confirmation = ['sendall_photo_added'];
                }

                $result = queue_broadcast($forward ? 'fwd' : 'sendall', $info, $audience);
                if ($result === 'sendall_5') {
                    edt_admin($confirmation, null, $message_id);
                } else {
                    $bot->delete_msg($fid, $message_id);
                }
                sm_admin([$result], ['send_panel']);
            }
            alert_admin(['none']);
            break;

        case 'sendall_preview':
            check_allow('sendall');
            $job = $db->get('jobs', '*', ['step[!]' => 'none']);
            if ($job) {
                sendallmsg($fid, $job);
                alert_admin(['sendall_preview_sent']);
            } else {
                alert_admin(['sendall_status_empty']);
            }
            break;

        case 'sendall_pause':
            check_allow('sendall');
            $db->update('jobs', ['paused' => 1], ['step[!]' => 'none']);
            render_sendall_status($message_id);
            alert_admin(['sendall_paused']);
            break;

        case 'sendall_resume':
            check_allow('sendall');
            $db->update('jobs', ['paused' => 0], ['step[!]' => 'none']);
            render_sendall_status($message_id);
            alert_admin(['sendall_resumed']);
            break;

        case 'sendall_status_refresh':
            check_allow('sendall');
            render_sendall_status($message_id);
            alert_admin(['none']);
            break;

        case 'sendall_full_cancel':
            check_allow('sendall');
            $db->update('jobs', ['step' => 'none', 'paused' => 0], ['step[!]' => 'none']);
            render_sendall_status($message_id);
            alert_admin(['sendall_cancelled']);
            break;

        default:

            break;
    }
}
