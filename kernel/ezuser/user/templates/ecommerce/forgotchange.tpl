<!-- start #breadcrumbs -->
<div id="breadcrumbs">
&nbsp; 
</div>
<!-- end #breadcrumbs -->
<!-- start #contentWrap -->
<div id="contentWrap">

<!-- BEGIN form_tpl -->
<form method="post" action="{www_dir}{index}/user/forgot/change/">

<h1 class="mainHeading">{intl-change_headline}</h1>

<hr noshade="noshade" size="4" />

<p class="error">{error_msg}</p>

<p>{intl-change_text}</p>

<p class="boxtext">{intl-new_password}:</p>
<input type="password" size="20" name="NewPassword" autocomplete="new-password" />

<p class="boxtext">{intl-verify_password}:</p>
<input type="password" size="20" name="VerifyPassword" autocomplete="new-password" />

<input type="hidden" name="Token" value="{token}" />
<br /><br />

<hr noshade="noshade" size="4" />

<input class="okbutton" name="SetPassword" type="submit" value="{intl-ok}" />
</form>
<!-- END form_tpl -->

<!-- BEGIN done_tpl -->
<h1 class="mainHeading">{intl-password_changed}</h1>
<hr noshade="noshade" size="4" />
<p>{intl-password_changed_text}</p>
<p><a href="{www_dir}{index}/user/login/">{intl-login}</a></p>
<!-- END done_tpl -->

<!-- BEGIN invalid_tpl -->
<h1 class="mainHeading">{intl-invalid_link}</h1>
<hr noshade="noshade" size="4" />
<p>{intl-invalid_link_text}</p>
<p><a href="{www_dir}{index}/user/forgot/">{intl-headline}</a></p>
<!-- END invalid_tpl -->
</div>
