<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

require_once __DIR__.'/DatasetComparisonText.php';

/** Shared plain text for saved dataset comparisons. Never changes the source record. */
final class ComparisonContextText {
    private array $labels;
    private array $words;

    public function __construct(string $lang) {
        $this->labels=DatasetComparisonText::get($lang)['context_labels'];
        $this->words=match($lang){
            'ru'=>['нет','да','не указано','Источник','Тип поиска','Выборка','Полные данные','Запрос','Страна','Устройство','Канал'],
            'ua','uk'=>['ні','так','не вказано','Джерело','Тип пошуку','Вибірка','Повні дані','Запит','Країна','Пристрій','Канал'],
            default=>['no','yes','not specified','Source','Search type','Sampled','Complete data','Query','Country','Device','Channel']
        };
        $this->labels+=array_combine(['provider','search_type','sampled','complete','query','country','device','channel'],array_slice($this->words,3));
        $this->labels['url']='URL';
    }

    public function value(mixed $value):string {
        if($value===null||$value==='')return $this->words[2];
        if(is_bool($value))return $this->words[(int)$value];
        if(!is_array($value))return (string)$value;
        if(!$value)return '—';
        $parts=[];
        foreach($value as $key=>$item){
            $name=$this->labels[$key]??$key;
            $text=$this->value($item);
            if(is_array($item)&&$item)$text='('.$text.')';
            $parts[]=is_int($key)?$text:$name.' — '.$text;
        }
        return implode(' · ',$parts);
    }

    public function period(mixed $period):string {
        if(!is_array($period)||!isset($period['start'],$period['end']))return $this->value($period);
        $range=$this->value($period['start']).' – '.$this->value($period['end']);
        unset($period['start'],$period['end']);
        if(in_array($period['kind']??null,['SUPPLIED_RANGE','SUPPLIED_DATE_RANGE'],true))unset($period['kind']);
        return $range.($period?' · '.$this->value($period):'');
    }

    public function source(mixed $context):string {
        if(!is_array($context)||!$context)return $this->value($context);
        $provider=$context['provider']??null;
        $name=match($provider){
            'google_ga4'=>'Google Analytics 4',
            'google_gsc'=>'Google Search Console',
            default=>$this->value($provider)
        };
        unset($context['provider']);
        if($provider==='google_ga4'&&($context['search_type']??null)===null)unset($context['search_type']);
        $ordered=[];
        foreach(['property','timezone','search_type','sampled','complete','filters'] as $key)
            if(array_key_exists($key,$context))$ordered[$key]=$context[$key];
        return $name.($context?' · '.$this->value($ordered+$context):'');
    }
}
