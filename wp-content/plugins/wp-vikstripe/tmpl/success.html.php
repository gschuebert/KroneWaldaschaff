<div class="stripe__payment__form__wrapper">
    <a href="<?php echo $checkout_session['url']; ?>" id="stripe_payment_button" class="<?= $this->get('btnclass', 'btn btn-primary')?>"><?= __('Pay Now', 'vikstripe'); ?></a>
</div>

<script type="text/javascript">

window.onload = configureClick;

function manageClick(event){
    // save the Stripe URL to redirect the customer later
    let stripeUrl = this.getAttribute('href');

    if (this.classList.contains('disabled') || !stripeUrl){
        event.preventDefault();
        return false;
    }

    // disable the HTML A element reference
    this.removeAttribute('href');

    // add the disabled class
    this.classList.add('disabled');

    // change the text
    this.innerText = 'Processing...';

    // style the HTML A element
    this.style.backgroundColor = '#6c757d'; // Gray (Bootstrap style disabled)
    this.style.borderColor = '#6c757d';
    this.style.pointerEvents = 'none';

    // manually redirect the customer
    window.location.href = stripeUrl;
}

function configureClick() {
    let aButton = document.getElementById('stripe_payment_button');
    aButton.onclick = manageClick;
}

</script>