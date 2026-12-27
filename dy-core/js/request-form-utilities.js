jQuery(() => {
    
	fixInputSpecialTypes();

	jQuery(window).on('load', () => {
		countryDropdown();
	});
});


const fixInputSpecialTypes = () => {


	//fixes paste unwanted numbers in number input
	jQuery('input[type="number"]').bind('paste', function(e) {
		
		e.preventDefault()

		const pasteValue = e.originalEvent.clipboardData.getData('Text')
		const sanitizedValue = pasteValue.replace(/[^0-9]/g, '')
	
		jQuery(this).val(sanitizedValue)

	})

	//fixes typing unwanted numbers in number input
	jQuery('input[type="number"]').on('keydown', function() {
		const inputValue = jQuery(this).val();
	
		// Use a single regular expression replacement
		const sanitizedValue = inputValue.replace(/[^0-9]/g, '')
	
		// Update the input field with the sanitized value
		jQuery(this).val(sanitizedValue);
	})

	//fixes typing unwanted numbers in number input
	jQuery('input[type="email"]').on('input', function() {
		let inputValue = jQuery(this).val();
	
		// Use a regular expression pattern for valid email characters
		let pattern = /^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+(?![\/\\])[a-zA-Z]+\.[a-zA-Z]{2,}$/;
	
		// Use a single regular expression test to check if the input is a valid email
		if (!pattern.test(inputValue)) {
			// If not a valid email, remove invalid characters
			let sanitizedInput = inputValue.replace(/[^a-zA-Z0-9._%+-@]/g, '').replace('/', '');
			// Update the input field with the sanitized value
			jQuery(this).val(sanitizedInput.toLowerCase());
		}
	});
	

}; 

// Check again when the request resolves in case another response already filled the select.
const emptyCountrySelects = selector => jQuery(selector).filter((_, field) => field.options.length <= 1);

const countryDropdown = () => {
  const { lang } = dyCoreArgs;

  const available = ['de', 'en', 'es', 'fr', 'it', 'ja'];
  const MAX_RETRIES = 5;
  const RETRY_DELAY = 2000;

  const delay = ms => new Promise(resolve => setTimeout(resolve, ms));

  const fetchCountryCodes = async (thisLang, step = 0) => {

	const {wpJsonUrl} = dyCoreArgs;

	const url = new URL(`${wpJsonUrl}/country-codes/${thisLang}`)

    const resp = await fetch(url);

    if (resp.ok) {
      return resp.json();
    }

    if (step < MAX_RETRIES) {
      await delay(RETRY_DELAY);
      return fetchCountryCodes(thisLang, step + 1);
    }

    throw new Error(`"${thisLang}.json" failed after ${MAX_RETRIES} retries`);
  };

  if (emptyCountrySelects('select.countrylist, select.countryCallingCode').length) {
    const thisLang = available.includes(lang) ? lang : 'en';

    fetchCountryCodes(thisLang)
      .then(data => countryOptions(data))
      .catch(err => console.error('countryDropdown error:', err));
  }
};

const countryOptions = data => {

	data = data
		.filter(i => i[0] && i[1])
		.sort((a, b) => a[1].localeCompare(b[1]));


	if(jQuery('.countrylist').length > 0)
	{
		renderCountryCodes(({className: 'countrylist', data}));
	}

	if(jQuery('.countryCallingCode').length > 0)
	{
		renderCountryCodes(({className: 'countryCallingCode', data}));
	}
}


const renderCountryCodes = ({className, data}) => {
	const fields = emptyCountrySelects(`select.${className}`);
	if (!fields.length || !data.length) return;

	fields.each(function() {
		
		const field = jQuery(this);
		const name = jQuery(field).attr('name');
		const hasCountryCallingCodes = jQuery(field).hasClass('countryCallingCode');

		data.forEach(x => {

			const countryFlag = x[3];
			const countryName = x[1];
			const countryCallingCode = x[2];
			const countryCode = x[0];
			const optionText = (hasCountryCallingCodes) 
				? `${countryName} ${countryFlag} +${countryCallingCode}`
				: `${countryName} ${countryFlag}`;

			const optionValue = (hasCountryCallingCodes) ? countryCallingCode : countryCode;
			const thisOption = jQuery('<option></option>').attr({'value': optionValue.replace('-', '')}).html(optionText);
			if (hasCountryCallingCodes) thisOption.attr('data-country', countryCode);
			jQuery(field).append(thisOption);

		});

		const countryKey = `${name}_iso`;
		if (hasCountryCallingCodes) {
			const placeholder = this.options[0];
			let selectedCountry;

			field.on('change blur', () => {
				if (this.selectedIndex <= 0) return;

				// Several countries can share a calling code. Keep the exact option.
				selectedCountry = this.options[this.selectedIndex];
				placeholder.value = selectedCountry.value;
				placeholder.text = selectedCountry.text.split(' ').slice(-2).join(' ');
				placeholder.selected = true;

				if (typeof Storage !== 'undefined') {
					sessionStorage.setItem(countryKey, selectedCountry.dataset.country);
				}
			});

			field.on('mousedown', () => {
				if (!selectedCountry || !placeholder.selected) return;
				placeholder.value = '';
				placeholder.text = '--';
				selectedCountry.selected = true;
				selectedCountry = null;
			});
		}

		if (typeof Storage === 'undefined') return;
		const storedValue = sessionStorage.getItem(name);
		if (!storedValue) return;

		let matches = field.find('option').filter((_, option) => option.value === storedValue);
		if (hasCountryCallingCodes && matches.length > 1) {
			const country = sessionStorage.getItem(countryKey);
			matches = matches.filter((_, option) => option.dataset.country === country);
			if (!matches.length) {
				// A previously saved number alone cannot identify the flag.
				this.options[0].value = storedValue;
				this.options[0].text = `+${storedValue}`;
				this.selectedIndex = 0;
				return;
			}
		}
		matches.prop('selected', true).trigger('change');
	});
}


const isValidValue = ({ name, value, thisForm }) => {
	if (!value) {
	  return false;
	}
  
	switch (name) {
	  case 'CVV2':
		return isValidCVV(value, jQuery(thisForm).find('input[name="CCNum"]').val());
	  case 'CCNum':
		return isValidCard(value);
	  case 'email':
		return isEmail(value);
	  case 'repeat_email':
		return isEmail(value) && value === jQuery(thisForm).find('input[name="email"]').val();
		case 'country_calling_code':
			return isNumber(value) && parseInt(value) >= 1;
	  case 'inquiry':
		return !isSpam(value);
	  default:
		return true;
	}
  };
  
  const isValidCVV = (value, ccValue) => {
    if (!value || !ccValue) {
        return false;
    }

    // Ensure CVV is numeric
    if (!/^\d+$/.test(value)) {
        return false;
    }

    // Determine card type based on first digit(s)
    let cardType;
    if (/^4/.test(ccValue)) {
        cardType = 'visa';
    } else if (/^5[1-5]/.test(ccValue) || /^2(2[2-9]|[3-6]\d|7[01])/.test(ccValue)) {
        cardType = 'mastercard';
    } else {
        return false; // Invalid card type
    }

	console.log({cardType})

    // Validate CVV length based on card type
    switch (cardType) {
        case 'visa':
        case 'mastercard':
            return value.length === 3;
        case 'amex':
            return value.length === 4;
        default:
            return false;
    }
};



const isValidCard = value => {
  
	if (/[^0-9-\s]+/.test(value))
	{
		return false;
	}

	let nCheck = 0;
	let bEven = false;
	value = value.replace(/\D/g, '');

	for (let n = value.length - 1; n >= 0; n--)
	{
		let cDigit = value.charAt(n);
		let nDigit = parseInt(cDigit, 10);

		if (bEven && (nDigit *= 2) > 9){
			nDigit -= 9;
		};

		nCheck += nDigit;
		bEven = !bEven;
	}

	return (nCheck % 10) == 0;
}

const isEmail = email => {
    const re = /^(([^<>()\[\]\\.,;:\s@"]+(\.[^<>()\[\]\\.,;:\s@"]+)*)|(".+"))@((\[[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}\])|(([a-zA-Z\-0-9]+\.)+[a-zA-Z]{2,}))$/;
    return re.test(String(email).toLowerCase());
}

const isSpam = str => {
	const emailRegex = /\b[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}\b/;
	const domainRegex = /\b(?:https?:\/\/)?(?:www\.)?([A-Za-z0-9.-]+\.[A-Za-z]{2,})\b/;
	const urlRegex = /\bhttps?:\/\/[^\s]+\b/;
  
	return (
	  emailRegex.test(str) ||
	  domainRegex.test(str) ||
	  urlRegex.test(str)
	);
}

const isNumber = value => {
	// Check if the value is a number as a string
	if (typeof value === 'string' && !isNaN(Number(value))) {
	  return true;
	}
  
	// Check if the value is a finite number (integer or float)
	if (typeof value === 'number' && isFinite(value)) {
	  return true;
	}
  
	return false;
  }
