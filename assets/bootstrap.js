import { startStimulusApp } from '@symfony/stimulus-bundle';
import ImageController from './controllers/image_controller.js';
import ImageUploadValidatorController from './controllers/image_upload_validator_controller.js';
import ProductSelectorController from './controllers/product_selector_controller.js';
import ShopifyApiTestController from './controllers/shopify_api_test_controller.js';
import ShopifyConnectionStatusController from './controllers/shopify_connection_status_controller.js';
import ShopifyTokenInputController from './controllers/shopify_token_input_controller.js';
import CsrfProtectionController from './controllers/csrf_protection_controller.js';
import ProfileValidationController from './controllers/profile_validation_controller.js';

const app = startStimulusApp();
// register any custom, 3rd party controllers here
app.register('app--image', ImageController);
app.register('image-upload-validator', ImageUploadValidatorController);
app.register('product-selector', ProductSelectorController);
app.register('shopify-test', ShopifyApiTestController);
app.register('shopify-connection-status', ShopifyConnectionStatusController);
app.register('shopify-token-input', ShopifyTokenInputController);
app.register('csrf-protection', CsrfProtectionController);
app.register('profile-validation', ProfileValidationController);
