jQuery(() => {
    
	fixInputSpecialTypes();
	countryDropdown();
});


const fixInputSpecialTypes = () => {


	//fixes paste unwanted numbers in number input
	jQuery('input[type="number"]').on('paste', function(e) {
		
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

const emptyCountryLists = () => jQuery('select.countrylist').filter((_, field) => field.options.length <= 1);

const countryRequests = new Map();
const countryPickers = new WeakMap();
const countryLanguages = ['de', 'en', 'es', 'fr', 'it', 'ja'];

const fetchCountryCodes = async (lang, attempt = 0) => {
	const response = await fetch(new URL(`${dyCoreArgs.wpJsonUrl}/country-codes/${lang}`));
	if (!response.ok) {
		if (attempt >= 5) throw new Error(`Could not load country codes (${response.status})`);
		await sleep(2000);
		return fetchCountryCodes(lang, attempt + 1);
	}

	// Localized country names in the directory contain named and numeric HTML entities.
	const decoder = document.createElement('textarea');
	const countries = (await response.json())
		.filter(([iso, , prefix]) => /^[A-Z]{2}$/.test(iso) && prefix)
		.map(([iso, name, prefix, flag]) => {
			decoder.innerHTML = (name || '').replaceAll('<', '&lt;');
			return {iso, name: decoder.value, prefix, flag, digits: prefix.replace(/\D/g, '')};
		});
	if (!countries.length) throw new Error('Empty country directory');
	return createCountryDirectory(countries, countryLanguages, lang);
};

const countryDropdown = () => {
	const inputs = document.querySelectorAll('input.countryCallingCode, input.countrylist');
	const lists = emptyCountryLists();
	if (!inputs.length && !lists.length) return;

	// Share the in-flight request and decoded directory. The endpoint handles browser caching.
	const lang = countryLanguages.includes(dyCoreArgs.lang) ? dyCoreArgs.lang : 'en';
	if (!countryRequests.has(lang)) {
		countryRequests.set(lang, fetchCountryCodes(lang).catch(error => {
			countryRequests.delete(lang);
			console.error('countryDropdown error:', error);
			return null;
		}));
	}
	const request = countryRequests.get(lang);
	inputs.forEach(field => {
		if (!countryPickers.has(field)) {
			countryPickers.set(field, createCountryPicker(field, countryDropdown));
		}
		countryPickers.get(field).load(request);
	});
	if (lists.length) request.then(directory => {
		if (directory) renderCountryLists(directory.countries);
	});
	return request;
};

const renderCountryLists = countries => {
	if (!countries.length) return;

	// Recheck after loading so concurrent requests cannot duplicate the options.
	emptyCountryLists().each(function() {
		for (const {iso, name, flag} of countries) {
			this.add(new Option(`${name} ${flag}`, iso));
		}

		const storedValue = dyFormSession.get(this.name);
		if (!storedValue) return;
		jQuery(this).find('option').filter((_, option) => option.value === storedValue)
			.prop('selected', true).trigger('change');
	});
};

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
	  case 'country':
	  case 'country_calling_code': {
		const selector = name === 'country' ? '.countrylist' : 'input.countryCallingCode';
		const field = jQuery(thisForm).find(selector)[0];
		if (field?.selectedOptions) return field.value === value;
		return countryPickers.get(field)?.isValid(value) === true;
	  }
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

    // Mastercard's 2-series spans 2221 through 2720 inclusive.
    const prefix = Number(String(ccValue).replace(/[\s-]/g, '').slice(0, 4));
    let cardType;
    if (/^4/.test(ccValue)) {
        cardType = 'visa';
    } else if (/^5[1-5]/.test(ccValue) || (prefix >= 2221 && prefix <= 2720)) {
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
