
// Dynamic Aviation calls storeFieldNames.includes() when submitting estimates.
const storeFieldNames = ['first_name', 'lastname', 'country_calling_code', 'phone', 'email', 'repeat_email', 'country', 'city', 'address'];
const storeFieldNameSet = new Set(storeFieldNames);

// A blocked or full session store must not prevent form use or submission.
const dyFormSession = {
    get(key) {
        try {
            return sessionStorage.getItem(key);
        } catch {
            return null;
        }
    },
    set(key, value) {
        try {
            if (value === null) sessionStorage.removeItem(key);
            else sessionStorage.setItem(key, value);
        } catch {
            // The current form still holds the value.
        }
    }
};

//refresh page to removed disabled button
window.addEventListener('pageshow', event =>  {
    if (event.persisted && dyFormSession.get('last_form_submit_url') === window.location.href) {
        dyFormSession.set('last_form_submit_url', null);
        window.location.reload();
    }

});

jQuery(() => {

    storePopulate();
	whatsappButton();
});

const sha512 = async (message)  => {
  // Encode the string as UTF-8 bytes
  const msgBuffer = new TextEncoder().encode(message);

  // Hash it
  const hashBuffer = await crypto.subtle.digest('SHA-512', msgBuffer);

  // Convert ArrayBuffer to hex string
  const hashArray = Array.from(new Uint8Array(hashBuffer));
  const hashHex = hashArray.map(b => b.toString(16).padStart(2, '0')).join('');

  return hashHex;
}


const whatsappButton = async () => {
    const modal = jQuery('#dy-whatsapp-modal')
    const qrcode = jQuery('#dy-whatsapp-qrcode')
    const link = jQuery('#dy-whatsapp-link > a')

    let { whatsappNumber } = dyCoreArgs
    let href = ''

    const dialog = modal[0];
    if (!dialog) return;
    let invoker;
    jQuery('#dy-whatsapp-modal-close').on('click', () => dialog.close());
    dialog.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            event.preventDefault();
            dialog.close();
        }
    });
    dialog.addEventListener('close', () => {
        if (invoker?.isConnected) invoker.focus();
    });

    jQuery('.button-whatsapp').click(async e => {
        e.preventDefault()

        if (!whatsappNumber) return

        if (!href) {
            const url = new URL(whatsappNumber, 'https://wa.me')
            const pageTitle = jQuery('title').text().trim()

            if (pageTitle) {
                url.searchParams.set('text', pageTitle)
            }

            href = url.href
        }

        if (/Android|webOS|iPhone|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent)) {
            window.location = href
            return
        }

        qrcode.empty()

        new QRCode('dy-whatsapp-qrcode', {
            text: href,
            width: 200,
            height: 200,
            colorDark: '#075e54',
            colorLight: '#dcf8c6',
            correctLevel: QRCode.CorrectLevel.H
        })

        link.attr('href', href)

        invoker = e.currentTarget;
        if (!dialog.open) dialog.show();
    })
}

let dyFormErrorIndex = 0;

// Describe custom validation without changing which values the caller accepts.
const showDyFormErrors = (form, names, message) => {
    const element = form?.jquery ? form[0] : form;
    if (!element) return;

    const errorId = element.dataset.dyErrorId || `dy-form-error-${++dyFormErrorIndex}`;
    element.dataset.dyErrorId = errorId;
    const invalidNames = new Set(names);
    const controls = [...element.querySelectorAll('input, select, textarea')];
    let summary = element.querySelector('.dy-form-errors');
    const labels = new Set();
    let firstInvalid;

    controls.forEach(control => {
        const invalid = invalidNames.has(control.name);
        const descriptions = (control.getAttribute('aria-describedby') || '')
            .split(/\s+/).filter(id => id && id !== errorId);
        if (invalid) {
            control.setAttribute('aria-invalid', 'true');
            descriptions.push(errorId);
            const label = control.labels?.[0]?.textContent.trim().replace(/\s+/g, ' ')
                || control.getAttribute('aria-label') || control.name;
            labels.add(label);
            if (!firstInvalid && !control.disabled && control.getClientRects().length) firstInvalid = control;
        } else if (control.getAttribute('aria-describedby')?.split(/\s+/).includes(errorId)) {
            control.removeAttribute('aria-invalid');
        }
        if (descriptions.length) control.setAttribute('aria-describedby', descriptions.join(' '));
        else control.removeAttribute('aria-describedby');
    });

    if (!invalidNames.size) {
        if (summary) summary.remove();
        return;
    }
    if (!summary) {
        summary = document.createElement('p');
        summary.id = errorId;
        summary.className = 'dy-form-errors';
        summary.setAttribute('role', 'alert');
        summary.tabIndex = -1;
        element.prepend(summary);
    }
    summary.textContent = `${message}: ${[...labels].join(', ')}`;
    (firstInvalid || summary).focus();
};

const formToArray = thisForm => {
   
    let data = thisForm
        .serializeArray()
        .map(o => {

        let {value} = o;

        if(typeof value === 'string')
        {
            o.value = o.value.trim();
        }

        return o;

     });
    
     thisForm.find('input:checkbox').each(function () { 
        const {name, checked: value} = this;

         data.push({ name, value });
     });
 
     thisForm.find(':disabled[name]').each(function () {
        const {name, value} = this;

         data.push({ name, value });
     });
     
     return data;
 };



let nonceCache
let nonceExpiresAt = 0

const getNonce = async (retry = 0) => {
    const { wpJsonUrl } = dyCoreArgs

    if (!Number.isInteger(retry) || retry < 0 || retry > 10) {
        throw new RangeError('retry must be an integer between 0 and 10')
    }

    if (Date.now() < nonceExpiresAt) {
        return nonceCache
    }

    for (let attempt = 0; attempt <= retry; attempt++) {
        const url = new URL(`${wpJsonUrl}/args`)

        url.searchParams.set('timestamp', Date.now().toString())

        const headers = new Headers({
            pragma: 'no-cache',
            'cache-control': 'no-cache'
        })

        try {
            const response = await fetch(url, {
                method: 'GET',
                headers
            })

            if (!response.ok) {
                let errorBody = ''

                try {
                    errorBody = await response.text()
                } catch {
                    errorBody = '[unable to read response body]'
                }

                throw new Error(
                    `Unable to get nonce from ${url}: ${response.status} ${response.statusText}` +
                    `${errorBody ? ` - ${errorBody}` : ''}\n${url}`
                )
            }

            const data = await response.json()

            nonceCache = data
            nonceExpiresAt = Date.now() + 10_000

            return data
        } catch (error) {
            console.error(
                `Nonce request failed (${attempt + 1}/${retry + 1}):`,
                error
            )

            if (attempt >= retry) {
                throw error
            }

            // Immediately continues to the next attempt
        }
    }
}

const handleSubmitButton = thisForm => {

    jQuery(thisForm).find('button').prop('disabled', true);

    dyFormSession.set('last_form_submit_url', window.location.href);
    
};

const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));

const executeTurnstileWithRetry = async (
    widgetId,
    {
        maxRetries = 5,
        timeoutMs = 30000,
        retryDelayMs = 1000
    } = {}
) => {
    let lastError;

    for (let attempt = 0; attempt <= maxRetries; attempt++) {
        try {
            const token = await new Promise((resolve, reject) => {
                let settled = false;
                let timeoutId;

                const finish = (callback, value) => {
                    if (settled) return;

                    settled = true;
                    clearTimeout(timeoutId);
                    delete window.dyTurnstileWaiters[widgetId];
                    callback(value);
                };

                const startTimeout = () => {
                    if (settled) return;

                    clearTimeout(timeoutId);
                    timeoutId = setTimeout(() => {
                        finish(reject, new Error('Turnstile token request timed out.'));
                    }, timeoutMs);
                };

                window.dyTurnstileWaiters[widgetId] = {
                    resolve: token => token
                        ? finish(resolve, token)
                        : finish(reject, new Error('Turnstile returned an empty token.')),
                    reject: error => finish(reject, error),
                    // Cloudflare's timeout callback owns the time spent solving a checkbox.
                    pause: () => clearTimeout(timeoutId),
                    resume: startTimeout
                };

                try {
                    startTimeout();
                    turnstile.execute(widgetId);
                } catch (error) {
                    finish(reject, error);
                }
            });

            return token;
        } catch (error) {
            lastError = error;
            // Stop this attempt before retrying or returning control to the form.
            turnstile.reset(widgetId);

            if (attempt === maxRetries) break;

            console.warn(
                `Turnstile attempt ${attempt + 1}/${maxRetries + 1} failed. Retrying...`,
                error
            );

            await sleep(retryDelayMs);
        }
    }

    throw lastError || new Error('Unable to obtain a Turnstile token.');
};

const signDyTransaction = async ({signUrl, signRequest, widgetId, maxRetries = 2}) => {
    let tx_id;
    let lastSignError;

    for (let attempt = 0; attempt <= maxRetries; attempt++) {
        if (attempt > 0) {
            await sleep(10000);
        }

        // Token failures have their own retry limit; only retry signing below.
        const signTransactionToken = await executeTurnstileWithRetry(widgetId);

        try {
            const signBody = new URLSearchParams({
                ...signRequest,
                'cf-turnstile-response': signTransactionToken
            });

            const signResponse = await fetch(signUrl, {
                method: 'POST',
                body: signBody
            });

            if (!signResponse.ok) {
                throw new Error(`Transaction signing failed: ${signResponse.status}`);
            }

            ({tx_id} = await signResponse.json());

            if (!tx_id) {
                throw new Error('Transaction signing returned no transaction ID.');
            }

            return tx_id;
        } catch (error) {
            lastSignError = error;

            if (attempt === maxRetries) {
                throw new Error(
                    `Transaction signing failed after ${maxRetries + 1} attempts.`,
                    {cause: error}
                );
            }

            console.warn(
                `Transaction signing attempt ${attempt + 1}/${maxRetries + 1} failed. Retrying in 10 seconds...`,
                error
            );
        } finally {
            // This token may have been consumed. Leave signing idle before the next step.
            turnstile.reset(widgetId);
        }
    }

    throw new Error('Transaction signing failed.', {cause: lastSignError});
};

const hasTurnstileWidgets = () => (
    typeof turnstile !== 'undefined'
    && typeof window?.dyTurnstileWidgets?.turnstileWidget1 !== 'undefined'
    && typeof window?.dyTurnstileWidgets?.turnstileWidget2 !== 'undefined'
    && window.dyTurnstileWaiters
);

let dyTransactionSubmitting = false;

const createFormSubmit = async form => {
    if (dyTransactionSubmitting) return false;

    //disable button to prevent double-click
    handleSubmitButton(form);

    const {lang} = dyCoreArgs;
    let formFields = formToArray(form);
	const method = String(form.attr('data-method')).toLowerCase();
	let action = atob(form.attr('data-action'));  
    const hasEmail = formFields.some(i => i.name === 'email');

    if(method === 'post' && hasEmail)
    {
        //lang param
        formFields.push({name: 'lang', value: lang});

        formFields.forEach(({name, value}) => {
            if (!storeFieldNameSet.has(name)) return;
            if (name === 'country_calling_code') {
                const field = form.find(`.countryCallingCode[name="${name}"]`)[0];
                if (field?.tagName === 'INPUT') return;
                if (field?.tagName === 'SELECT') {
                    // Older selects cache only the ISO. Complete the pair only if it still matches.
                    const iso = dyFormSession.get(`${name}_iso`);
                    const matches = iso && Array.from(field.options).some(option =>
                        option.dataset.country === iso && option.value === value
                    );
                    if (!matches) return;
                }
            }
            dyFormSession.set(name, value);
        });

        if (hasTurnstileWidgets()) {
            dyTransactionSubmitting = true;

            try {

                const {turnstileWidget1, turnstileWidget2} = window.dyTurnstileWidgets || {};

                

                const { wpJsonUrl, post_id, txSignSlug } = dyCoreArgs;
                const signUrl = new URL(`${wpJsonUrl}/${txSignSlug}/${post_id}`);
                const signRequest = {
                    dy_request: form.find('[name="dy_request"]').val() || '',
                    email: form.find('[name="email"]').val() || '',
                    action: 'sign-transaction'
                };
                const tx_id = await signDyTransaction({
                    signUrl,
                    signRequest,
                    widgetId: turnstileWidget1
                });

                formFields = formFields.filter(({ name }) => (
                    name !== 'cf-turnstile-response' && name !== 'tx_id'
                ));
                formFields.push({ name: 'tx_id', value: tx_id });

                const submitTransactionToken = await executeTurnstileWithRetry(turnstileWidget2);

                formFields.push({
                    name: 'cf-turnstile-response',
                    value: submitTransactionToken
                });

            } catch (error) {
                dyTransactionSubmitting = false;
                console.error('Turnstile submission failed:', error);
                form.find('button').prop('disabled', false);
                alert(error.message || 'Unable to submit the form. Please try again.');
                return false;
            }
        }
    }

    formSubmit({method, action, formFields});
};

const formSubmit = ({method, action, formFields}) => {

	const newForm =  document.createElement('form');
	newForm.method = method;
	newForm.action = action;    


    formFields.forEach(i => {
        let input = document.createElement('input');
        input.name = i.name;
        input.value = i.value;
        newForm.appendChild(input);
    });

    //console.log({formFields});

    document.body.appendChild(newForm);

    newForm.submit();
};

const storePopulate = () => {
	
    if(typeof Storage !== 'undefined')
    {
        jQuery('form').each(function(){
            const thisForm = jQuery(this);

            if(thisForm.attr('data-action') &&  thisForm.attr('data-method'))
            {
                const formFields = formToArray(thisForm);
                
                formFields.forEach(i => {
                    const name = i.name;
                    if (!storeFieldNameSet.has(name)) return;
                    const field = thisForm.find('[name="'+name+'"]');
                    // The directory restores these fields. Setting an unloaded select's
                    // value deselects its placeholder and drops the field from serializeArray().
                    if (field.is('input.countryCallingCode')
                        || (field.is('select.countryCallingCode, select.countrylist') && field[0].options.length <= 1)) return;
                    const value = dyFormSession.get(name);
                    const tag = field.prop('tagName');
                    const type = field.attr('type');
                    
                    if(value)
                    {
                        if(tag == 'INPUT')
                        {
                            if(type == 'checkbox' || type == 'radio')
                            {
                                field.prop('checked', true);
                            }
                            else
                            {
                                field.val(value);
                            }
                        }
                        else if(tag == 'TEXTAREA' || tag == 'SELECT')
                        {
                            field.val(value);
                        }			
                    }
                });
            }
        });
    }
}

const sendGa4Event = (eventName, eventParams = {}) => {
	const destination = (
		typeof dyCoreArgs !== 'undefined'
		&& dyCoreArgs.google_analytics_id
	)
		? dyCoreArgs.google_analytics_id
		: '';

	if(typeof window.gtag !== 'function' || !destination)
	{
		return false;
	}

    window.gtag('event', eventName, {
        ...eventParams,
        send_to: destination
    });

	return true;
};

