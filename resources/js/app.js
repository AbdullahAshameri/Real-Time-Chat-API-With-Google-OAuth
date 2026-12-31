import './bootstrap';

import Alpine from 'alpinejs';
import chatRoom from './chatRoom';

window.Alpine = Alpine;
Alpine.data('chatRoom', chatRoom);

Alpine.start();
