<script>
  $(function() { $('#jatsVerifySettings').pkpHandler('$.pkp.controllers.form.AjaxFormHandler'); });
</script>
<form class="pkp_form" id="jatsVerifySettings" method="post" action="{url router=\PKP\core\PKPApplication::ROUTE_COMPONENT op="manage" category="generic" plugin=$pluginName verb="settings" save=true}">
  {csrf}
  {fbvFormArea id="jatsVerifySettingsArea"}
    {fbvFormSection label="plugins.generic.jatsVerify.apiKey" description="plugins.generic.jatsVerify.apiKey.description"}
      {fbvElement type="text" password="true" id="apiKey" value=$apiKey size=$fbvStyles.size.LARGE}
    {/fbvFormSection}
  {/fbvFormArea}
  {fbvFormButtons submitText="common.save" hideCancel=true}
</form>
