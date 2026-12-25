<?php


namespace Support;


use ApiLib\GlobalApi;
use Modules\Plugins\Support\Attachments\AttachmentException;
use Modules\Plugins\Support\Attachments\AttachmentStorage;

class func
{

    const BASE_CATEGORY_LAST_ID = 9;

    public $this_main = false;
    private $settings = array();
    //Language/support.lang.php
    public $category = array(
        //0 => 'Выберите категорию',
        1 => 'Общие вопросы',
        2 => 'Сайт, Форум, ЛК',
        3 => 'Ошибки клиента',
        4 => 'Ошибки игры',
        5 => 'Блокировка аккаунта/персонажа',
        6 => 'Пропажа предметов',
        7 => 'Жалоба на бота',
        8 => 'Проблемы с пополнением пожертвованиями',
        9 => 'Прочее',

    );
    public $payment_list = array(
        'unitpay',
        'payu',
        'paypal',
        'payop',
        'paygol',
        'enot',
        'interkassa',
        'primepayments',
        'unitpay_two',
        'hotskins',
        'interkassa_two',
        'paypalych',
        'paypalych_two',
        'moneytigo',
        'stripe',
        'pagseguro',
        'binance',
        'portmone',
        'capitalist',
        'pgs',
        'monobank',
        'b2pay',
        'antilopay',
        'cryptocloud',
        'paddle',
        'paymntspro',
        'hydracode',
        'severpay',
        'severpay_byn',
        'severpay_rub',
        'severpay_rub2',
        'settlepay_pix',
        'settlepay_cbucvu',
        'abankcomua',
        'betatransfer',
        'wayforpay',
        'liqpay',
        'pay4game',
        'changecoins',
    );
    //Список тикетов
    public $tickets = array(
            'awaiting_user' => array(),      //Ожидает ответа от пользователя
            'awaiting_admin' => array(),  //Ожидает ответа от администратора
            'closed' => array(),    //Закрыт
        );
    public function __construct($this_main)
    {
        /**@var $this_main \Modules\Plugins\Support\Support*/
        $this->this_main = $this_main;
        $this->settings = getConfig('support') ?: array();

        if (isset(get_instance()->config['payment_system']['sorting_pay'])) {
            $this->payment_list = get_instance()->config['payment_system']['sorting_pay'];
        }

        $userData = [
            'balance_total' => get_instance()->session->getTotalBalance(),
            'success_orders' => get_instance()->session->getSuccessOrders()
        ];

        foreach($this->payment_list as $system) {

            $availabilityConfigs = get_instance()->config['payment_system']['availability_settings'][$system] ?? null;

            if($availabilityConfigs) {

                $userTotal = (int) $availabilityConfigs['user_total'] ?? null;
                $userSuccessOrders = (int) $availabilityConfigs['success_orders'] ?? null;
                $condition = $availabilityConfigs['condition'] ?? null;

                if ($userTotal !== null && $userSuccessOrders !== null && $condition !== null) {
                    if ($condition === 'and') {
                        if ($userData['balance_total'] < $userTotal || $userData['success_orders'] < $userSuccessOrders) {
                            $this->payment_list = array_diff($this->payment_list, [$system]);
                        }
                    } elseif ($condition === 'or') {
                        if ($userData['balance_total'] < $userTotal && $userData['success_orders'] < $userSuccessOrders) {
                            $this->payment_list = array_diff($this->payment_list, [$system]);
                        }
                    }
                }
            }

        }

    }

    public function widget_ticket_index(){

        get_instance()->seo->addTeg('head', 'bpdt_css', 'link', array('rel' => 'stylesheet', 'href' => VIEWPATH.'/panel/assets/js/plugins/bootstrap-dynamic-tabs/bootstrap-dynamic-tabs.css'));
        get_instance()->seo->addTeg('head', 'support_css', 'link', array('rel' => 'stylesheet', 'href' => VIEWPATH.'/panel/assets/css/support.css?v='.filemtime(ROOT_DIR.VIEWPATH.'/panel/assets/css/support.css')));
        get_instance()->seo->addTeg('footer', 'bpdt_js', 'script', array('src' => VIEWPATH.'/panel/assets/js/plugins/bootstrap-dynamic-tabs/bootstrap-dynamic-tabs.js'));
        get_instance()->seo->addTeg('head', 'magnific_css', 'link', array('rel' => 'stylesheet', 'href' => VIEWPATH.'/panel/assets/js/plugins/magnific-popup/magnific-popup.css'));
        get_instance()->seo->addTeg('footer', 'magnific_js', 'script', array('src' => VIEWPATH.'/panel/assets/js/plugins/magnific-popup/jquery.magnific-popup.min.js'));

        return get_instance()->fenom->fetch(
            get_tpl_file('widget_ticket_index.tpl', get_class($this->this_main)),
            array_merge(
                array(
                    'content_ticket_list' => $this->fragment_ticket_list(),
                    'char_list' => get_instance()->session->getGameChars(),
                    'new_ticket_form' => $this->new_ticket_form(0, false),
                    'base_categories' => $this->has_settings() ? array_column($this->categories(), 'base_id') : range(1, 9),
                    'limits' => $this->limits()

                ),
                get_lang('support.lang')
            )

        );


    }

    /* AJAX */

    public function ajax_get_all_ticket(){

        $api = new GlobalApi();
        $vars = array('temp');

        if (get_instance()->session->isLogin()) {

            $response = $api->get_all_tickets($vars);

            if ($response['ok']) {

                if (isset($response['error'])) {
                    if (isset($response["response"]->input))
                        $send = get_instance()->ajaxmsg->notify($response['error'])->input_error($response["response"]->input)->danger();
                    else
                        $send = get_instance()->ajaxmsg->notify($response['error'])->danger();

                } else {

                    if (isset($response["response"]->data->user_data)) {


                        $data = json_encode($response["response"]->data);
                        $data = json_decode($data, true);
                        get_instance()->session->updateSessionDB($data);
                        get_instance()->session->rebootSession();


                        $send = get_instance()->ajaxmsg->html($this->fragment_ticket_list(), '#ticket-list-all')->notify((string)$response["response"]->success)->success();

                    } else
                        $send = get_instance()->ajaxmsg->notify(get_lang('signin.lang')['signin_ajax_login_error'])->danger();

                }

            } else {
                $send = get_instance()->ajaxmsg->notify('Error: ' . $response['http_error'] . '<br>Code: ' . $response['http_code'])->danger();
            }

        }else
            $send = get_instance()->ajaxmsg->notify(get_lang('api.lang')['session_lost'])->location('sign-in')->danger();


        return $send;

    }

    public function ajax_open_ticket(){

        $api = new GlobalApi();
        $vars = array();

        if (get_instance()->session->isLogin()) {


            //Проверка сервера
            if (!isset($_REQUEST['tid']) OR empty($_REQUEST['tid']))
                return get_instance()->ajaxmsg->notify(get_lang('support.lang')['support_ajax_empty_tid'])->danger();
            else
                $vars['tid'] = intval($_REQUEST['tid']);



            $response = $api->get_ticket($vars);


            if ($response['ok']) {

                if (isset($response['error'])) {
                    if (isset($response["response"]->input))
                        $send = get_instance()->ajaxmsg->notify($response['error'])->input_error($response["response"]->input)->danger();
                    else
                        $send = get_instance()->ajaxmsg->notify($response['error'])->danger();

                } else {

                    if (isset($response["response"]->ticket)) {

                        $data = json_encode($response["response"]->ticket);
                        $data = json_decode($data, true);
                        /*->notify((string)$response["response"]->success)*/
                        $send = get_instance()->ajaxmsg->callback('window.openTicket',$data);

                    } else
                        $send = get_instance()->ajaxmsg->notify(get_lang('signin.lang')['signin_ajax_login_error'])->danger();
                }

            } else {
                $send = get_instance()->ajaxmsg->notify('Error: ' . $response['http_error'] . '<br>Code: ' . $response['http_code'])->danger();
            }

        }else
            $send = get_instance()->ajaxmsg->notify(get_lang('api.lang')['session_lost'])->location('sign-in')->danger();


        return $send;


    }

    public function ajax_change_ticket_type(){
        if (get_instance()->session->isLogin()) {

            //Проверка сервера
            if (!isset($_REQUEST['category']))
                return get_instance()->ajaxmsg->notify(get_lang('support.lang')['support_ajax_empty_category'])->danger();
            else
                $category = intval($_REQUEST['category']);

            $send = get_instance()->ajaxmsg->html($this->new_ticket_form($category, true), '#content-new-ticket')->success();
        }else
            $send = get_instance()->ajaxmsg->notify(get_lang('api.lang')['session_lost'])->location('sign-in')->danger();

        return $send;

    }

    private function attachments(){

        $limits = $this->limits();

        try {
            return (new AttachmentStorage(ROOT_DIR))->save($this->uploaded_files(), $limits['files'], $limits['size']);
        } catch (AttachmentException $e) {
            return array('error' => $this->attachment_error($e));
        }

    }

    private function uploaded_files(){

        $files = $_FILES['files'] ?? null;

        if (!is_array($files) OR !isset($files['name'], $files['tmp_name'], $files['error']))
            return array();

        $names = (array) $files['name'];
        $tmp_names = (array) $files['tmp_name'];
        $errors = (array) $files['error'];
        $chosen = $this->chosen_files();
        $uploads = array();

        foreach ($names as $i => $name) {

            if (!is_string($name) OR !is_string($tmp_names[$i] ?? null) OR !is_int($errors[$i] ?? null))
                throw new AttachmentException(AttachmentException::UPLOAD);

            if ($errors[$i] === UPLOAD_ERR_NO_FILE AND $name === '')
                continue;

            if ($chosen !== null) {
                $key = array_search($name, $chosen, true);
                if ($key === false)
                    continue;
                unset($chosen[$key]);
            }

            $uploads[] = array('name' => $name, 'tmp_name' => $tmp_names[$i], 'error' => $errors[$i]);
        }

        return $uploads;
    }

    private function chosen_files(){

        $list = $_POST['fileuploader-list-files'] ?? null;
        $list = is_string($list) ? json_decode($list, true) : null;

        if (!is_array($list))
            return null;

        $names = array();
        foreach ($list as $item) {
            if (is_array($item) AND is_string($item['file'] ?? null) AND strpos($item['file'], '0:/') === 0)
                $names[] = substr($item['file'], 3);
        }

        return $names;
    }

    private function attachment_error(AttachmentException $e){

        $lang = get_lang('file.uploader.lang');
        $name = htmlspecialchars($e->getFileName(), ENT_QUOTES, 'UTF-8');

        switch ($e->getReason()) {
            case AttachmentException::TYPE:
                return $lang['accepted_file_types'] . $name;
            case AttachmentException::SIZE:
                return $name . $lang['max_file_size'];
            case AttachmentException::COUNT:
                return $lang['max_number_of_files'];
            case AttachmentException::STORAGE:
                return $lang['invalid_folder_path'];
            default:
                return $lang[$e->getCode()] ?? $lang['default'];
        }
    }

    private function delete_refused_attachments(array $vars, array $response){

        if (empty($vars['attachments']))
            return;

        if ($response['ok'])
            $refused = isset($response['error']) || !isset($response['response']->data->user_data);
        else
            $refused = $response['http_code'] >= 400 && $response['http_code'] < 500;

        if ($refused)
            (new AttachmentStorage(ROOT_DIR))->delete($vars['attachments']);
    }

    public function ajax_create_ticket(){
        $api = new GlobalApi();
        $vars = array();


        if (!isset($_REQUEST['category']) OR empty($_REQUEST['category']))
            return get_instance()->ajaxmsg->notify(get_lang('support.lang')['support_ajax_empty_category'])->danger();
        else
            $vars['category'] = $_REQUEST['category'];

        $is_base_category = (int) $vars['category'] <= self::BASE_CATEGORY_LAST_ID;

        if ($is_base_category AND empty($_REQUEST['details']))
            return get_instance()->ajaxmsg->notify(get_lang('support.lang')['support_ajax_empty_details'])->danger();
        else
            $vars['details'] = $_REQUEST['details'] ?? null;

        if ($is_base_category AND empty($_REQUEST['title']))
            return get_instance()->ajaxmsg->notify(get_lang('support.lang')['support_ajax_empty_title'])->danger();
        else
            $vars['title'] = $_REQUEST['title'] ?? null;

        if ($is_base_category AND empty($_REQUEST['message']))
            return get_instance()->ajaxmsg->notify(get_lang('support.lang')['support_ajax_empty_message'])->danger();
        else
            $vars['message'] = $_REQUEST['message'] ?? null;

        if (get_instance()->session->isLogin()) {

            $attachments = $this->attachments();
            if (isset($attachments['error']))
                return get_instance()->ajaxmsg->notify($attachments['error'])->danger();
            elseif (!empty($attachments))
                $vars['attachments'] = $attachments;

            if ($is_base_category) {
                $response = $api->create_ticket($vars);
            } else {
                $api = new \ApiLib\v2\Plugins\Support();
                $response = $api->createTicket($vars);
            }

            $this->delete_refused_attachments($vars, $response);

            if ($response['ok']) {

                if (isset($response['error'])) {
                    if (isset($response["response"]->input))
                        $send = get_instance()->ajaxmsg->notify($response['error'])->input_error($response["response"]->input)->danger();
                    else
                        $send = get_instance()->ajaxmsg->notify($response['error'])->danger();

                } else {

                    if (isset($response["response"]->data->user_data)) {

                        $data = json_encode($response["response"]->data);
                        $data = json_decode($data, true);
                        get_instance()->session->updateSessionDB($data);
                        get_instance()->session->rebootSession();

                        //tid
                        $ticket = json_encode($response["response"]->ticket);
                        $ticket = json_decode($ticket, true);

                        $send = get_instance()->ajaxmsg->html($this->fragment_ticket_list(), '#ticket-list-all')->notify((string)$response["response"]->success)->callback('window.openTicket',$ticket);
                    } else
                        $send = get_instance()->ajaxmsg->notify(get_lang('signin.lang')['signin_ajax_login_error'])->danger();
                }

            } else {
                $send = get_instance()->ajaxmsg->notify('Error: ' . $response['http_error'] . '<br>Code: ' . $response['http_code'])->danger();
            }

        }else
            $send = get_instance()->ajaxmsg->notify(get_lang('api.lang')['session_lost'])->location('sign-in')->danger();


        return $send;

    }

    public function ajax_send_msg(){
        $api = new GlobalApi();
        $vars = array();

        if (!isset($_REQUEST['ticket_id']) OR empty($_REQUEST['ticket_id']))
            return get_instance()->ajaxmsg->notify(get_lang('support.lang')['support_ajax_empty_tid'])->danger();
        else
            $vars['tid'] = intval($_REQUEST['ticket_id']);

        if (empty($_REQUEST['message']) OR !is_string($_REQUEST['message']))
            return get_instance()->ajaxmsg->notify(get_lang('support.lang')['support_ajax_empty_message'])->danger();
        else
            $vars['message'] = $_REQUEST['message'];

        if (get_instance()->session->isLogin()) {

            $attachments = $this->attachments();
            if (isset($attachments['error']))
                return get_instance()->ajaxmsg->notify($attachments['error'])->danger();
            elseif (!empty($attachments))
                $vars['attachments'] = $attachments;

            $response = $api->answer_ticket($vars);

            $this->delete_refused_attachments($vars, $response);

            if ($response['ok']) {

                if (isset($response['error'])) {
                    if (isset($response["response"]->input))
                        $send = get_instance()->ajaxmsg->notify($response['error'])->input_error($response["response"]->input)->danger();
                    else
                        $send = get_instance()->ajaxmsg->notify($response['error'])->danger();

                } else {

                    if (isset($response["response"]->data->user_data)) {

                        $data = json_encode($response["response"]->data);
                        $data = json_decode($data, true);
                        get_instance()->session->updateSessionDB($data);
                        get_instance()->session->rebootSession();

                        $message = array(
                            'tid' => $vars['tid'],
                            'text' => htmlspecialchars($vars['message'], ENT_QUOTES, 'UTF-8'),
                            'attachments' => isset($vars['attachments']) ? $vars['attachments'] : null,
                            'date_create' => date("Y-m-d H:i:s"),
                        );

                        $send = get_instance()->ajaxmsg->html($this->fragment_ticket_list(), '#ticket-list-all')/*->notify((string)$response["response"]->success)*/->callback('window.sendTicket',$message);
                    } else
                        $send = get_instance()->ajaxmsg->notify(get_lang('signin.lang')['signin_ajax_login_error'])->danger();
                }

            } else {
                $send = get_instance()->ajaxmsg->notify('Error: ' . $response['http_error'] . '<br>Code: ' . $response['http_code'])->danger();
            }

        }else
            $send = get_instance()->ajaxmsg->notify(get_lang('api.lang')['session_lost'])->location('sign-in')->danger();


        return $send;
    }

    public function fragment_ticket_list(){

        if (isset(get_instance()->session->getSession()["user_data"]["support"]["ticket_list"])){

            $ticket_list = get_instance()->session->getSession()["user_data"]["support"]["ticket_list"];
            if (is_array($ticket_list) AND count($ticket_list) > 0){
                //0-создан, 1-есть ответственный, 2-получен ответ, 3-ожидает ответа, 4- отменён, 5-закрыт
                foreach ($ticket_list as $ticket) {

                    if (in_array($ticket['status'], array(2))){
                        $this->tickets['awaiting_user'][] = $ticket;
                    }elseif (in_array($ticket['status'], array(0,1,3))){
                        $this->tickets['awaiting_admin'][] = $ticket;
                    }elseif (in_array($ticket['status'], array(4,5))){
                        $this->tickets['closed'][] = $ticket;
                    }
                }
            }
        }

        return get_instance()->fenom->fetch(
            get_tpl_file('fragment_ticket_list.tpl', get_class($this->this_main)),
            array_merge(
                array(
                    'tickets' => $this->tickets
                ),
                get_lang('support.lang')
            )
        );
    }

    public function new_ticket_form($type = 1, $ajax = false){

        switch ($type){
            case 6:
                $template = 'template_ticket_6.tpl';
                $param = array();
                break;
            case 7:
                $template = 'template_ticket_7.tpl';
                $param = array();
                break;
            case 8:
                $template = 'template_ticket_8.tpl';
                $param = array(
                    'payment_system' => get_instance()->config['payment_system'],
                    'payment_list' => $this->payment_list
                );
                break;
            default:
                $template = 'template_ticket_0.tpl';
                $param = array();
        }

        $lang = get_lang('support.lang');
        $limits = $this->limits();
        $lang['form_title_title_files'] = strtr($lang['form_title_title_files'], array('{files}' => $limits['files'], '{size}' => $limits['size']));

        if ($this->has_settings()) {
            $category = $this->find_category((int) $type);
            $type = $category['id'] ?? 0;
            $lang['category'] = array_column($this->categories(), 'name', 'id');

            $template = 'template_ticket_fields.tpl';
            $param = array(
                'fields' => $this->category_fields($category),
                'payments' => array_filter($this->payment_list, function ($system) {
                    return (get_instance()->config['payment_system'][$system] ?? false) === true;
                }),
            );
        }

        return get_instance()->fenom->fetch(
            get_tpl_file('new_ticket_form.tpl', get_class($this->this_main)),
            array_merge(
                array(
                    'ajax' => $ajax,
                    'category_select' => $type,
                    'template_ticket' => get_instance()->fenom->fetch(get_tpl_file($template, get_class($this->this_main)),array_merge($param,$lang)),
                ),
                $lang
            )
        );
    }

    private function has_settings(){
        return !empty($this->settings['categories']);
    }

    private function categories(){

        $categories = array();
        foreach ($this->settings['categories'] ?? array() as $category) {
            $name = $this->translate($category['names']);
            if ((int) $category['status'] === 1 AND $name !== '')
                $categories[$category['id']] = array('name' => $name) + $category;
        }

        return $categories;
    }

    private function find_category($id){

        $categories = $this->categories();
        if (isset($categories[$id]))
            return $categories[$id];

        foreach ($categories as $category) {
            if ($id > 0 AND (int) $category['base_id'] === $id)
                return $category;
        }

        return reset($categories) ?: array();
    }

    private function category_fields($category){

        $fields = array();
        foreach ($category['fields'] ?? array() as $field) {
            $fields[] = array(
                'key' => $field['key'],
                'type' => $field['type'],
                'required' => (int) $field['required'] === 1,
                'label' => $this->translate($field['labels']),
                'hint' => $this->translate($field['hints']),
                'options' => array_filter(array_map(array($this, 'translate'), $field['options'] ?? array()), 'strlen'),
            );
        }

        return $fields;
    }

    private function limits(){

        $player = $this->settings['attachments']['player'] ?? array();

        return array(
            'files' => max(1, (int) ($player['max_files'] ?? LIMIT_FILES)),
            'size' => max(1, (int) ($player['max_size_mb'] ?? MAX_SIZE)),
        );
    }

    private function translate($texts){

        $text = (string) ($texts[select_lang()] ?? '');

        return $text !== '' ? $text : (string) ($texts[get_instance()->config['site']['language_active']] ?? '');
    }

}
