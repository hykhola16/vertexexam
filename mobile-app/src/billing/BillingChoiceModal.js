import React from 'react';
import {
  ActivityIndicator,
  Image,
  Modal,
  Pressable,
  StyleSheet,
  Text,
  View,
} from 'react-native';

const googlePlayIcon = require('../../assets/google-play-prism.png');
const vertexExamIcon = require('../../assets/app-icon.png');

export default function BillingChoiceModal({
  visible,
  playBillingChoiceImageUrl,
  busy = false,
  onGooglePlay,
  onCashfree,
  onCancel,
}) {
  return (
    <Modal
      visible={Boolean(visible)}
      transparent
      animationType="fade"
      statusBarTranslucent
      onRequestClose={onCancel}
    >
      <View style={styles.backdrop}>
        <View style={styles.card}>
          <Text style={styles.title}>Choose payment method</Text>

          <Text style={styles.subtitle}>
            Select how you would like to complete this premium purchase.
          </Text>

          <Pressable
            disabled={busy}
            onPress={onGooglePlay}
            style={({ pressed }) => [
              styles.option,
              pressed && !busy ? styles.pressed : null,
            ]}
          >
            <View style={styles.optionHeader}>
              <Image
                source={googlePlayIcon}
                style={styles.brandLogo}
                resizeMode="contain"
              />

              <Text style={styles.brandName}>
                Google Play
              </Text>
            </View>

            {playBillingChoiceImageUrl ? (
              <Image
                source={{ uri: playBillingChoiceImageUrl }}
                style={styles.playPaymentImage}
                resizeMode="contain"
              />
            ) : null}

            <Text style={styles.optionAction}>
              Continue with Google Play
            </Text>
          </Pressable>

          <Pressable
            disabled={busy}
            onPress={onCashfree}
            style={({ pressed }) => [
              styles.option,
              pressed && !busy ? styles.pressed : null,
            ]}
          >
            <View style={styles.optionHeader}>
              <Image
                source={vertexExamIcon}
                style={styles.brandLogo}
                resizeMode="contain"
              />

              <Text style={styles.brandName}>
                Vertex Exam
              </Text>
            </View>

            <Text style={styles.optionAction}>
              Continue with Vertex Exam
            </Text>
          </Pressable>

          {busy ? (
            <View style={styles.busyRow}>
              <ActivityIndicator />

              <Text style={styles.busyText}>
                Preparing secure payment
              </Text>
            </View>
          ) : null}

          <Pressable
            disabled={busy}
            onPress={onCancel}
            style={styles.cancelButton}
          >
            <Text style={styles.cancelText}>
              Cancel
            </Text>
          </Pressable>
        </View>
      </View>
    </Modal>
  );
}

const styles = StyleSheet.create({
  backdrop: {
    flex: 1,
    justifyContent: 'center',
    padding: 20,
    backgroundColor: 'rgba(15, 23, 42, 0.55)',
  },

  card: {
    width: '100%',
    maxWidth: 480,
    alignSelf: 'center',
    borderRadius: 24,
    padding: 20,
    backgroundColor: '#FFFFFF',
  },

  title: {
    fontSize: 22,
    fontWeight: '800',
    color: '#111827',
    textAlign: 'center',
  },

  subtitle: {
    marginTop: 7,
    marginBottom: 18,
    fontSize: 14,
    lineHeight: 20,
    color: '#667085',
    textAlign: 'center',
  },

  option: {
    minHeight: 142,
    marginBottom: 12,
    padding: 16,
    borderWidth: 1,
    borderColor: '#D0D5DD',
    borderRadius: 18,
    backgroundColor: '#FFFFFF',
    justifyContent: 'center',
  },

  pressed: {
    opacity: 0.72,
  },

  optionHeader: {
    minHeight: 40,
    flexDirection: 'row',
    alignItems: 'center',
  },

  brandLogo: {
    width: 40,
    height: 40,
  },

  brandName: {
    flex: 1,
    marginLeft: 12,
    fontSize: 17,
    fontWeight: '700',
    color: '#101828',
  },

  playPaymentImage: {
    width: '100%',
    height: 42,
    marginTop: 10,
  },

  optionAction: {
    marginTop: 11,
    fontSize: 14,
    fontWeight: '700',
    color: '#175CD3',
  },

  busyRow: {
    flexDirection: 'row',
    justifyContent: 'center',
    alignItems: 'center',
    marginTop: 5,
  },

  busyText: {
    marginLeft: 8,
    fontSize: 13,
    color: '#475467',
  },

  cancelButton: {
    minHeight: 44,
    alignItems: 'center',
    justifyContent: 'center',
    marginTop: 4,
  },

  cancelText: {
    fontSize: 14,
    fontWeight: '700',
    color: '#475467',
  },
});
