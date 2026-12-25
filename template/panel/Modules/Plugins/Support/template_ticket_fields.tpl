{set $accounts = $.site.session->session.user_data.account}
{foreach $fields as $field}
    {if $field.type == 'account'}
        {if $accounts['error_exception']?}
        {elseif $.php.is_array($accounts) AND $.php.count($accounts)}
            <div class="form-group row">
                <label class="col-lg-3 col-form-label text-right border-right" for="account_name">{$field.label|escape}</label>
                <div class="col-lg-7">
                    <select id="account_name" name="details[account_name]" class="form-control">
                        <option value="0">{$form_title_select}</option>
                        {foreach $accounts as $login => $info}
                            <option value="{$login}">{$login} {if $.php.is_array($info.char_list) AND $.php.count($info.char_list)}({$.php.count($info.char_list)}){/if}</option>
                        {/foreach}
                    </select>
                </div>
            </div>
            <div class="form-group row">
                <label class="col-lg-3 col-form-label text-right border-right" for="char_id">{$form_title_char}</label>
                <div class="col-lg-7">
                    <select id="char_id" name="details[char_name]" class="form-control">
                        <option value="0">{$form_title_char_select}</option>
                    </select>
                </div>
            </div>
        {/if}
    {else}
        <div class="form-group row">
            <label class="col-lg-3 col-form-label text-right border-right" for="field_{$field.key}">{$field.label|escape}{if $field.required} <span class="text-danger">*</span>{/if}</label>
            <div class="col-lg-7">
                {if $field.type == 'theme'}
                    <input type="text" id="field_{$field.key}" name="title" class="form-control" placeholder="{$form_title_title_text}">
                {elseif $field.type == 'payment' AND $.php.count($payments)}
                    <div class="row gutters-tiny">
                        {foreach $payments as $pay}
                            <span class="col-sm-2 col-3 cc-selector-2">
                                <input id="{$pay}" type="radio" name="details[{$field.key}]" value="{$pay}">
                                <label class="drinkcard-cc" for="{$pay}">
                                    <img class="img-fluid" src="/template/panel/assets/media/payment/{$pay}.png" alt="{$pay}">
                                </label>
                            </span>
                        {/foreach}
                    </div>
                {elseif $field.type == 'bool'}
                    <div class="custom-control custom-radio pt-5">
                        <input class="custom-control-input" type="radio" id="field_{$field.key}" name="details[{$field.key}]" value="yes">
                        <label class="custom-control-label" for="field_{$field.key}">{$form_title_yse}</label>
                        <input class="custom-control-input" type="radio" id="field_{$field.key}_no" name="details[{$field.key}]" value="no">
                        <label class="custom-control-label ml-50" for="field_{$field.key}_no">{$form_title_no}</label>
                    </div>
                {elseif $field.type == 'list'}
                    <select id="field_{$field.key}" name="details[{$field.key}]" class="form-control">
                        <option value="">{$form_title_select}</option>
                        {foreach $field.options as $option}
                            <option value="{$option|escape}">{$option|escape}</option>
                        {/foreach}
                    </select>
                {elseif $field.type == 'number'}
                    <input type="number" step="any" id="field_{$field.key}" name="details[{$field.key}]" class="form-control">
                {elseif $field.type == 'date' OR $field.type == 'time'}
                    <input type="{$field.type}" id="field_{$field.key}" name="details[{$field.key}]" class="form-control">
                {else}
                    <input type="text" id="field_{$field.key}" name="details[{$field.key}]" class="form-control">
                {/if}
                {if $field.hint}
                    <small class="form-text text-muted">{$field.hint|escape}</small>
                {/if}
            </div>
        </div>
    {/if}
{/foreach}

<div class="form-group row">
    <label class="col-lg-3 col-form-label text-right border-right" for="support_message">{$form_title_message} <span class="text-danger">*</span></label>
    <div class="col-lg-7">
        <textarea id="support_message" name="message" rows="9" class="form-control" placeholder="{$form_title_message_text}"></textarea>
    </div>
</div>
