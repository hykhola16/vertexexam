import 'react-native-gesture-handler';
import '@expo/metro-runtime';
import 'expo/src/Expo.fx';
import { AppRegistry } from 'react-native';

import App from './App';

// Use a direct root registration to avoid Expo's dev keep-awake wrapper,
// which is currently throwing "Unable to activate keep awake" on Android.
AppRegistry.registerComponent('main', () => App);
