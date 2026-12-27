<?php if (!isset($embed_mode)) : ?>
<h1><?php echo htmlspecialchars($form->name)?></h1>
<?php endif; ?>

<?php if (erLhcoreClassFormRenderer::isCollected()) : $msg = erTranslationClassLhTranslation::getInstance()->getTranslation('form/fill','Information collected');$hideSuccessButton = true; ?>
	<?php include(erLhcoreClassDesign::designtpl('lhkernel/alert_success.tpl.php'));?>
	<?php echo $form->post_content?>

    <?php if (strpos($form->post_content,'name="ReturnButton"') === false) : ?>
	<a class="btn btn-secondary btn-sm" name="ReturnButton" href="<?php if (isset($action_url)) : ?><?php echo $action_url?><?php else : ?><?php echo erLhcoreClassDesign::baseurl('form/fill')?><?php endif;?>/<?php echo $form->id?>?new"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('form/fill','Return');?></a>
    <?php endif; ?>

<?php else : ?>

<?php $errors = erLhcoreClassFormRenderer::getErrors();
if (!empty($errors)) : ?>
		<?php include(erLhcoreClassDesign::designtpl('lhkernel/validation_error.tpl.php'));?>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" action="<?php if (isset($action_url)) : ?><?php echo $action_url?><?php else : ?><?php echo erLhcoreClassDesign::baseurl('form/fill')?><?php endif;?>/<?php echo $form->id?>">
	<?php echo $content?>

    <?php if (isset($jsVars) && is_array($jsVars)) : foreach ($jsVars as $index => $item) : if (!is_scalar($item)) { continue; } ?>
        <?php echo erLhcoreClassFormRenderer::renderHiddenInput('jsvar[' . $index . ']', $item)?>

    <?php endforeach;endif;?>

    <?php if (isset($custom_fields)) : ?>
    <?php echo erLhcoreClassFormRenderer::renderHiddenInput('custom_fields', json_encode($custom_fields))?>
    <?php endif; ?>

    <?php if (isset($chat_id)) : ?>
    <?php echo erLhcoreClassFormRenderer::renderHiddenInput('chat_id', $chat_id)?>
    <?php endif; ?>

    <?php if (isset($hash)) : ?>
    <?php echo erLhcoreClassFormRenderer::renderHiddenInput('hash', $hash)?>
    <?php endif; ?>

    <?php if (strpos($content,'name="SubmitForm"') === false) : ?>
        <div>
            <input type="submit" class="btn btn-secondary btn-sm" value="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('form/fill','Submit');?>" name="SubmitForm" />
        </div>
    <?php endif; ?>
</form>

<?php endif; ?>