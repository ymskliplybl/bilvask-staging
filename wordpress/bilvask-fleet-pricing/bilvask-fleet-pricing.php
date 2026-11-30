<?php
/**
 * Plugin Name: Bilvask Fleet Pricing
 * Description: Editable Gutenberg rate table and fleet calculator. No bookings, payments or enquiries.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
add_action('init',function(){
    wp_register_script('bilvask-fleet-editor',plugins_url('editor.js',__FILE__),['wp-blocks','wp-element','wp-block-editor'],'1.0.0',true);
    wp_register_script('bilvask-fleet-view',plugins_url('calculator.js',__FILE__),[],'1.0.0',true);
    register_block_type('bilvask/fleet-pricing',[
        'api_version'=>3,'editor_script'=>'bilvask-fleet-editor',
        'render_callback'=>function($attributes,$content){
            wp_enqueue_script('bilvask-fleet-view');
            $uid=wp_unique_id('bilvask-fleet-');
            ob_start(); ?>
            <div class="bv-fleet-pricing" data-bilvask-fleet>
                <div class="price-card"><h3>Dømi um prísir</h3><?php echo $content; // Core Table block, filtered by WordPress. ?>
                <p class="price-note">Prísirnir eru vegleiðandi. Mvg. og endaligar treytir verða váttað í tilboðnum.</p></div>
                <div class="calculator">
                    <div><div class="eyebrow">FINN TÍN PRÍS</div><h3>Hvussu stórur er tykkara floti?</h3></div>
                    <div class="range-field"><label for="<?php echo esc_attr($uid); ?>range">Vel flotastødd</label><input data-fleet-range id="<?php echo esc_attr($uid); ?>range" type="range" min="1" max="200" value="20"><div class="range-limits"><span>1 bilur</span><span>200 bilar</span></div></div>
                    <div class="calculator-controls"><div class="field"><label for="<?php echo esc_attr($uid); ?>size">Tal av bilum</label><input data-fleet-size id="<?php echo esc_attr($uid); ?>size" type="number" min="1" max="100000" step="1" value="20" inputmode="numeric"></div>
                    <fieldset><legend>Sáttmálatíð</legend><div class="term-options"><label><input type="radio" name="<?php echo esc_attr($uid); ?>term" value="3" checked><span>3 ár</span></label><label><input type="radio" name="<?php echo esc_attr($uid); ?>term" value="5"><span>5 ár</span></label></div></fieldset>
                    <div class="calculator-result" aria-live="polite"><strong data-fleet-price>—</strong><span data-fleet-label>fyri hvørt vask</span></div></div>
                    <a href="#fyrispurningur" class="button">Fá tilboð til flotan <span class="button-chevron" aria-hidden="true"></span></a>
                </div>
            </div>
            <?php return ob_get_clean();
        }
    ]);
});
