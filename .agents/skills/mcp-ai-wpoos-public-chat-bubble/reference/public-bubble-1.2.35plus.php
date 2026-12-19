<?php
/**
 * NV oOS public bubble — simple mode for 1.2.35+ (verified on 1.2.38).
 *
 * Paste the body (without the opening <?php tag) into a WPCode PHP snippet set
 * to run "everywhere" on the front end. Replace {{GREETING}}.
 *
 * What it does:
 *  1. Guests do not load the slash-command autocomplete bundle, so the
 *     /slash-command/list 401 disappears.
 *  2. A quiet greeting line is added under the panel title.
 *  3. The Jobs / tasks UI is removed as chat.js injects it, and cron-status
 *     monitoring is stopped.
 *  4. The bubble config disables the tasks drawer.
 *
 * 1.2.35+ fixes chat_theme and the session stream endpoint, so neither the
 * localStorage dark-mode pin nor the sessionStreamEndpoint deletion is needed.
 * (See public-bubble.php for the pre-1.2.35 variant with both workarounds.)
 *
 * Safe to deactivate at any time.
 */

add_action(
	'wp_footer',
	static function () {
		if ( ! is_user_logged_in() ) {
			wp_dequeue_script( 'wp-mcp-ai-slash-commands' );
			wp_dequeue_script( 'wp-mcp-ai-command-autocomplete' );
		}

		$greeting = '{{GREETING}}';

		$js = '(function(){'
			. 'if(!document.querySelector(".wp-mcp-ai-chat-bubble")){return;}'
			. 'function stripConfig(){'
			. 'var inst=window.wpMcpAiChatInstances||{};'
			. 'var ids=Object.keys(inst);'
			. 'for(var i=0;i<ids.length;i++){'
			. 'var el=document.getElementById(ids[i]);'
			. 'if(!el||!el.closest||!el.closest(".wp-mcp-ai-chat-bubble")){continue;}'
			. 'var c=inst[ids[i]];if(!c){continue;}'
			. 'try{c.chatTasksDrawer=false;}catch(e){}'
			. '}'
			. '}'
			. 'function stopJobs(){'
			. 'if(!window.wpMcpAiCronStatus||!window.wpMcpAiCronStatus.stopMonitoring){return;}'
			. 'var cs=document.querySelectorAll(".wp-mcp-ai-chat-bubble [id^=\'wp-mcp-ai-chat-\']");'
			. 'for(var i=0;i<cs.length;i++){window.wpMcpAiCronStatus.stopMonitoring(cs[i].id);}'
			. '}'
			. 'function stripJobs(){'
			. 'var junk=document.querySelectorAll(".wp-mcp-ai-chat-bubble .wp-mcp-ai-chat__cron-status, .wp-mcp-ai-chat-bubble .wp-mcp-ai-chat__tasks-btn, .wp-mcp-ai-chat-bubble .wp-mcp-ai-chat__tasks-drawer");'
			. 'var removed=false;'
			. 'for(var j=0;j<junk.length;j++){if(junk[j].parentNode){junk[j].parentNode.removeChild(junk[j]);removed=true;}}'
			. 'if(removed){stopJobs();}'
			. '}'
			. 'var greeting=' . wp_json_encode( $greeting ) . ';'
			. 'function add(){'
			. 'stripJobs();stripConfig();'
			. 'var heads=document.querySelectorAll(".wp-mcp-ai-chat-bubble__panel-header");'
			. 'for(var i=0;i<heads.length;i++){'
			. 'var h=heads[i];'
			. 'if(h.querySelector(".wp-mcp-ai-chat-bubble__panel-subtitle")){continue;}'
			. 'var t=h.querySelector(".wp-mcp-ai-chat-bubble__panel-title");'
			. 'if(!t){continue;}'
			. 'var w=document.createElement("span");'
			. 'w.className="wp-mcp-ai-chat-bubble__panel-titlewrap";'
			. 'h.insertBefore(w,t);'
			. 'w.appendChild(t);'
			. 'var s=document.createElement("span");'
			. 's.className="wp-mcp-ai-chat-bubble__panel-subtitle";'
			. 's.textContent=greeting;'
			. 'w.appendChild(s);'
			. '}'
			. '}'
			. 'stripConfig();'
			. 'if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",add);}else{add();}'
			. 'if(window.MutationObserver){'
			. 'var mo=new MutationObserver(function(){stripJobs();stripConfig();});'
			. 'var roots=document.querySelectorAll(".wp-mcp-ai-chat-bubble");'
			. 'for(var r=0;r<roots.length;r++){mo.observe(roots[r],{subtree:true,childList:true,attributes:true,attributeFilter:["class"]});}'
			. '}'
			. '})();';

		wp_print_inline_script_tag( $js );
	},
	5
);
