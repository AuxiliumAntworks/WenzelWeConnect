<?php
namespace App\Views;

final class PaginationRenderer
{
    public static function render(array $query, string $requestUri, array $state): string {
    static $instance = 0;
    $instance++;
    $total = (int)($state['total'] ?? 0);
    $perPage = (int)($state['per_page'] ?? 25);
    $page = (int)($state['page'] ?? 1);
    $pages = (int)($state['pages'] ?? 1);
    $offset = (int)($state['offset'] ?? 0);
    $from = $total > 0 ? $offset + 1 : 0;
    $to = min($total, $offset + $perPage);
    $hidden = '';
    foreach ($query as $key => $value) {
        if (in_array((string)$key, ['page','per_page'], true)) { continue; }
        if (is_array($value)) { continue; }
        $hidden .= '<input type="hidden" name="'.e((string)$key).'" value="'.e((string)$value).'">';
    }
    $paginationSelectId = 'wc-pagination-size-' . $instance;
    $size = '<form method="get" class="w-pagination-size wc-pagination__size">'.$hidden.'<input type="hidden" name="page" value="1"><label for="'.e($paginationSelectId).'">Einträge pro Seite</label><select class="uk-select uk-form-small wc-pagination__select" id="'.e($paginationSelectId).'" name="per_page" onchange="this.form.submit()">';
    foreach (($state['allowed'] ?? [25,50,100]) as $option) {
        $size .= '<option value="'.(int)$option.'"'.((string)$perPage === (string)$option ? ' selected' : '').'>'.(int)$option.'</option>';
    }
    $size .= '</select></form>';
    $links = '<nav class="w-pagination-links wc-pagination__links" aria-label="Seitennavigation">';
    $links .= $page > 1
        ? '<a class="wc-pagination__link wc-pagination__link--direction" href="'.e(\App\Services\PaginationService::url($requestUri, $query, ['page'=>$page-1,'per_page'=>$perPage])).'" rel="prev"><span aria-hidden="true">‹</span><span>Zurück</span></a>'
        : '<span class="wc-pagination__link wc-pagination__link--direction is-disabled" aria-disabled="true"><span aria-hidden="true">‹</span><span>Zurück</span></span>';
    $start = max(1, $page - 2); $end = min($pages, $page + 2);
    if ($start > 1) {
        $links .= '<a class="wc-pagination__link" href="'.e(\App\Services\PaginationService::url($requestUri, $query, ['page'=>1,'per_page'=>$perPage])).'" aria-label="Seite 1">1</a>';
        if ($start > 2) { $links .= '<span class="w-pagination-ellipsis wc-pagination__ellipsis" aria-hidden="true">…</span>'; }
    }
    for ($i=$start; $i<=$end; $i++) {
        $links .= $i === $page
            ? '<span class="wc-pagination__link is-active" aria-current="page" aria-label="Seite '.(int)$i.'">'.(int)$i.'</span>'
            : '<a class="wc-pagination__link" href="'.e(\App\Services\PaginationService::url($requestUri, $query, ['page'=>$i,'per_page'=>$perPage])).'" aria-label="Seite '.(int)$i.'">'.(int)$i.'</a>';
    }
    if ($end < $pages) {
        if ($end < $pages-1) { $links .= '<span class="w-pagination-ellipsis wc-pagination__ellipsis" aria-hidden="true">…</span>'; }
        $links .= '<a class="wc-pagination__link" href="'.e(\App\Services\PaginationService::url($requestUri, $query, ['page'=>$pages,'per_page'=>$perPage])).'" aria-label="Seite '.(int)$pages.'">'.(int)$pages.'</a>';
    }
    $links .= $page < $pages
        ? '<a class="wc-pagination__link wc-pagination__link--direction" href="'.e(\App\Services\PaginationService::url($requestUri, $query, ['page'=>$page+1,'per_page'=>$perPage])).'" rel="next"><span>Weiter</span><span aria-hidden="true">›</span></a>'
        : '<span class="wc-pagination__link wc-pagination__link--direction is-disabled" aria-disabled="true"><span>Weiter</span><span aria-hidden="true">›</span></span>';
    $links .= '</nav>';
    return '<div class="w-paginationbar wc-pagination"><div class="w-pagination-meta wc-pagination__meta" aria-live="polite">'.(int)$from.'–'.(int)$to.' von '.(int)$total.'</div>'.$size.$links.'</div>';
}

    public static function liveSearchScript(string $inputId, int $delayMs = 450): string {
    $inputJson = json_encode($inputId, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $delay = max(150, min(1500, $delayMs));
    return '<script>(function(){var input=document.getElementById('.$inputJson.');if(!input||!input.form)return;var form=input.form,timer=null,last=input.value||"",composing=false;function submitNow(){if(composing)return;window.clearTimeout(timer);var page=form.querySelector("input[name=page]");if(page)page.value="1";if((input.value||"")===last)return;last=input.value||"";if(form.requestSubmit)form.requestSubmit();else form.submit();}input.addEventListener("compositionstart",function(){composing=true;});input.addEventListener("compositionend",function(){composing=false;window.clearTimeout(timer);timer=window.setTimeout(submitNow,'.$delay.');});input.addEventListener("input",function(){window.clearTimeout(timer);timer=window.setTimeout(submitNow,'.$delay.');});input.addEventListener("keydown",function(ev){if(ev.key==="Enter"){ev.preventDefault();submitNow();}});})();</script>';
}

}
