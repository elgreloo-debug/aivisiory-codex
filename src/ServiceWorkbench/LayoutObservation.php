<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/Analyses.php';

/** One supplied observation in CSS pixels. Does not launch or attest to a browser. */
final class LayoutObservation
{
    public static function review(array $data):array
    {
        $fields=['observed_at','viewport_width','viewport_height','content_width','form_operable',
            'button_right','offer_top','offer_bottom','before_y','after_y','navigation_names'];
        if(array_diff(array_keys($data),$fields))throw new \InvalidArgumentException('UNKNOWN_LAYOUT_FIELD');
        $at=Input::stamp($data['observed_at']??null);
        $w=Input::integer($data['viewport_width']??null,1,10000);
        $h=Input::integer($data['viewport_height']??null,1,10000);
        $operable=$data['form_operable']??null;
        if($operable!==null&&!is_bool($operable))throw new \InvalidArgumentException('INVALID_INTERACTION');
        foreach(['button_right','offer_top','offer_bottom','before_y','after_y'] as $key){
            $v=$data[$key]??null;
            if($v!==null&&(!(is_int($v)||is_float($v))||!is_finite($v)||abs($v)>1000000))
                throw new \InvalidArgumentException('INVALID_COORDINATE');
        }
        $overflow=null;
        if(isset($data['content_width'])){
            $width=Input::integer($data['content_width'],1,100000);
            $mobile=Analyses::run('mobile',['observed_at'=>$at,'viewport_width'=>$w,'content_width'=>$width]);
            $overflow=$mobile['metrics']['horizontal_overflow'];
        }
        $inside=null;
        if(isset($data['offer_top'],$data['offer_bottom'])){
            if($data['offer_bottom']<=$data['offer_top'])throw new \InvalidArgumentException('INVALID_RECT');
            $inside=$data['offer_top']>=0&&$data['offer_bottom']<=$h;
        }
        $missing=null;
        if(isset($data['navigation_names'])){
            $names=$data['navigation_names'];
            if(!is_array($names)||!array_is_list($names)||!$names||count($names)>500)
                throw new \InvalidArgumentException('INVALID_CONTROLS');
            $missing=0;
            foreach($names as $name)if(Input::text($name,500,true)==='')++$missing;
        }
        return ['scope'=>'IMPORTED_LAYOUT_ONLY','provider_verified'=>false,'observed_at'=>$at,
            'viewport_width'=>$w,'viewport_height'=>$h,'horizontal_overflow'=>$overflow,
            'form_without_horizontal_scroll'=>$overflow===null||$operable===null?null:!$overflow&&$operable,
            'narrow_button_overflow'=>$w<=480&&isset($data['button_right'])?$data['button_right']>$w:null,
            'offer_inside_vertical_bounds'=>$inside,'unnamed_controls'=>$missing,
            'displacement_px'=>isset($data['before_y'],$data['after_y'])?$data['after_y']-$data['before_y']:null];
    }
}
